<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
use XMLWriter;
use ZipArchive;

class XlsxNilai
{
    public const HEADERS = ['NIS', 'ID Siswa', 'Judul', 'Jenis', 'Nilai', 'Bobot', 'Catatan'];

    public const MAX_ROWS = 500;

    public const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const SHEET_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const OFFICE_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const PACKAGE_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private const PART_LIMIT = 2_000_000;

    /** @return array<int, list<string|null>> */
    public function read(string $path): array
    {
        $this->requireExtensions();
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            $this->invalid('File harus berupa workbook Excel .xlsx yang valid.');
        }

        try {
            $this->checkArchive($zip);
            $sheet = $this->firstSheet($zip);
            $strings = $this->sharedStrings($zip);
            $xpath = $this->sheetXpath($sheet, 'worksheet');
            if ($xpath->query('/x:worksheet/x:sheetData')->length !== 1) {
                $this->invalid('Lembar Excel tidak memiliki tabel nilai yang valid.');
            }

            $grid = [];
            foreach ($xpath->query('/x:worksheet/x:sheetData/x:row') as $row) {
                $number = $row->getAttribute('r');
                if (! preg_match('/^[1-9][0-9]{0,5}$/D', $number) || (int) $number > self::MAX_ROWS + 1 || isset($grid[(int) $number])) {
                    $this->invalid('Gunakan maksimal '.self::MAX_ROWS.' baris data sesuai template.');
                }

                $cells = array_fill(0, count(self::HEADERS), null);
                $seen = [];
                foreach ($xpath->query('x:c', $row) as $cell) {
                    if (! preg_match('/^([A-G])([1-9][0-9]{0,5})$/D', $cell->getAttribute('r'), $address) || $address[2] !== $number || isset($seen[$address[1]])) {
                        $this->invalid('Kolom pada baris '.$number.' tidak sesuai template Excel.');
                    }
                    $seen[$address[1]] = true;
                    $cells[ord($address[1]) - ord('A')] = $this->readCell($cell, $xpath, $strings, (int) $number);
                }
                $grid[(int) $number] = $cells;
            }

            if (array_map(fn ($cell) => mb_strtolower(trim($cell ?? '')), $grid[1] ?? []) !== array_map(mb_strtolower(...), self::HEADERS)) {
                $this->invalid('Judul kolom tidak sesuai. Unduh dan gunakan template nilai SINTAS.');
            }

            unset($grid[1]);
            ksort($grid);

            return $grid;
        } finally {
            $zip->close();
        }
    }

    /** @param array<string, iterable<list<int|float|string|null>>> $sheets */
    public function write(array $sheets): string
    {
        $this->requireExtensions();
        $path = tempnam(sys_get_temp_dir(), 'sintas-nilai-');
        if ($path === false) {
            throw new RuntimeException('File Excel sementara tidak dapat dibuat.');
        }

        $zip = new ZipArchive;
        $opened = false;
        try {
            $opened = $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true;
            if (! $opened) {
                throw new RuntimeException('Workbook Excel tidak dapat dibuat.');
            }

            $workbook = '<workbook xmlns="'.self::SHEET_NS.'" xmlns:r="'.self::OFFICE_REL.'"><bookViews><workbookView/></bookViews><sheets>';
            $links = '<Relationships xmlns="'.self::PACKAGE_REL.'">';
            $types = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
            $index = 0;
            foreach ($sheets as $name => $rows) {
                $index++;
                $sheet = 'worksheets/sheet'.$index.'.xml';
                $workbook .= '<sheet name="'.htmlspecialchars($name, ENT_XML1 | ENT_QUOTES, 'UTF-8').'" sheetId="'.$index.'" r:id="rId'.$index.'"/>';
                $links .= '<Relationship Id="rId'.$index.'" Type="'.self::OFFICE_REL.'/worksheet" Target="'.$sheet.'"/>';
                $types .= '<Override PartName="/xl/'.$sheet.'" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
                $this->put($zip, 'xl/'.$sheet, $this->sheetXml($rows));
            }
            $links .= '<Relationship Id="styles" Type="'.self::OFFICE_REL.'/styles" Target="styles.xml"/>';
            $this->put($zip, '[Content_Types].xml', $types.'</Types>');
            $this->put($zip, '_rels/.rels', '<Relationships xmlns="'.self::PACKAGE_REL.'"><Relationship Id="rId1" Type="'.self::OFFICE_REL.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $this->put($zip, 'xl/workbook.xml', $workbook.'</sheets></workbook>');
            $this->put($zip, 'xl/_rels/workbook.xml.rels', $links.'</Relationships>');
            $this->put($zip, 'xl/styles.xml', $this->styles());
            $closed = $zip->close();
            $opened = false;
            if (! $closed) {
                throw new RuntimeException('Workbook Excel tidak dapat disimpan.');
            }

            return $path;
        } catch (Throwable $exception) {
            if ($opened) {
                $zip->close();
            }
            unlink($path);

            throw $exception;
        }
    }

    private function checkArchive(ZipArchive $zip): void
    {
        if ($zip->numFiles > 128) {
            $this->invalid('Workbook terlalu kompleks. Salin nilai ke template SINTAS.');
        }

        $total = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->statIndex($index);
            if ($entry === false || str_ends_with(strtolower($entry['name']), 'vbaproject.bin')) {
                $this->invalid('Workbook tidak valid atau berisi makro.');
            }
            $total += $entry['size'];
            if ($total > 10_000_000) {
                $this->invalid('Isi file Excel terlalu besar. Pisahkan data menjadi beberapa file.');
            }
        }
    }

    private function firstSheet(ZipArchive $zip): DOMDocument
    {
        $workbook = $this->xml($zip, 'xl/workbook.xml');
        $xpath = $this->sheetXpath($workbook, 'workbook');
        $sheet = $xpath->query('/x:workbook/x:sheets/x:sheet')->item(0);
        if (! $sheet instanceof DOMElement) {
            $this->invalid('Workbook Excel tidak mempunyai lembar nilai.');
        }

        $rels = $this->xml($zip, 'xl/_rels/workbook.xml.rels');
        foreach ($rels->getElementsByTagNameNS(self::PACKAGE_REL, 'Relationship') as $link) {
            if ($link->getAttribute('Id') !== $sheet->getAttributeNS(self::OFFICE_REL, 'id')) {
                continue;
            }
            $target = $link->getAttribute('Target');
            if ($link->getAttribute('Type') === self::OFFICE_REL.'/worksheet' && ! $link->hasAttribute('TargetMode')
                && preg_match('~^(?:/xl/)?(worksheets/[A-Za-z0-9_-]+\.xml)$~D', $target, $path)) {
                return $this->xml($zip, 'xl/'.$path[1]);
            }
        }

        $this->invalid('Referensi lembar nilai Excel tidak valid.');
    }

    /** @return list<string> */
    private function sharedStrings(ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }

        $document = $this->xml($zip, 'xl/sharedStrings.xml');
        $xpath = $this->sheetXpath($document, 'sst');
        $strings = [];
        foreach ($xpath->query('/x:sst/x:si') as $item) {
            $strings[] = $this->richText($xpath, $item);
        }

        return $strings;
    }

    private function readCell(DOMElement $cell, DOMXPath $xpath, array $strings, int $row): ?string
    {
        if ($xpath->query('x:f', $cell)->length > 0) {
            $this->invalid('Baris '.$row.' berisi rumus. Salin sebagai nilai sebelum mengimpor.');
        }
        $value = $xpath->query('x:v', $cell)->item(0)?->textContent;
        $type = $cell->getAttribute('t');

        if ($type === 'inlineStr') {
            $inline = $xpath->query('x:is', $cell)->item(0);

            return $inline instanceof DOMElement ? $this->richText($xpath, $inline) : null;
        }
        if ($type === 's' && $value !== null && ctype_digit($value) && isset($strings[(int) $value])) {
            return $strings[(int) $value];
        }
        if (in_array($type, ['', 'n', 'str'], true)) {
            return $value;
        }

        $this->invalid('Baris '.$row.' berisi sel yang tidak didukung. Gunakan teks dan angka.');
    }

    private function richText(DOMXPath $xpath, DOMElement $element): string
    {
        $text = '';
        foreach ($xpath->query('x:t | x:r/x:t', $element) as $node) {
            $text .= $node->textContent;
        }

        return $text;
    }

    private function sheetXpath(DOMDocument $document, string $root): DOMXPath
    {
        if ($document->documentElement?->localName !== $root || $document->documentElement?->namespaceURI !== self::SHEET_NS) {
            $this->invalid('Struktur workbook tidak sesuai format .xlsx.');
        }
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('x', self::SHEET_NS);

        return $xpath;
    }

    private function xml(ZipArchive $zip, string $part): DOMDocument
    {
        $entry = $zip->statName($part);
        if ($entry === false || $entry['size'] < 1 || $entry['size'] > self::PART_LIMIT) {
            $this->invalid('File Excel tidak lengkap atau lembar nilainya terlalu besar.');
        }

        $raw = $zip->getFromName($part, self::PART_LIMIT + 1);
        $document = new DOMDocument;
        if ($raw === false || strlen($raw) > self::PART_LIMIT
            || ! $document->loadXML($raw, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $document->doctype !== null) {
            $this->invalid('Struktur XML pada file Excel tidak valid.');
        }

        return $document;
    }

    private function sheetXml(iterable $rows): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('worksheet');
        $writer->writeAttribute('xmlns', self::SHEET_NS);
        $writer->writeRaw('<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>');
        $writer->writeRaw('<cols><col min="1" max="2" width="19" customWidth="1" style="2"/><col min="3" max="4" width="32" customWidth="1"/><col min="5" max="30" width="18" customWidth="1"/></cols>');
        $writer->startElement('sheetData');
        $number = 0;
        foreach ($rows as $row) {
            $number++;
            $writer->startElement('row');
            $writer->writeAttribute('r', (string) $number);
            foreach ($row as $index => $value) {
                if ($value === null) {
                    continue;
                }
                $writer->startElement('c');
                $writer->writeAttribute('r', $this->column($index + 1).$number);
                if ($number === 1) {
                    $writer->writeAttribute('s', '1');
                }
                if (is_string($value)) {
                    $writer->writeAttribute('t', 'inlineStr');
                    $writer->startElement('is');
                    $writer->startElement('t');
                    $writer->writeAttribute('xml:space', 'preserve');
                    $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '';
                    $writer->text(preg_replace('/_x([0-9a-fA-F]{4})_/', '_x005F_x$1_', $text));
                    $writer->endElement();
                    $writer->endElement();
                } else {
                    $writer->writeElement('v', (string) $value);
                }
                $writer->endElement();
            }
            $writer->endElement();
        }
        $writer->endElement();
        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }

    private function column(int $index): string
    {
        $name = '';
        while ($index > 0) {
            $index--;
            $name = chr(ord('A') + $index % 26).$name;
            $index = intdiv($index, 26);
        }

        return $name;
    }

    private function styles(): string
    {
        return '<styleSheet xmlns="'.self::SHEET_NS.'">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF115E59"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private function put(ZipArchive $zip, string $path, string $xml): void
    {
        if (! $zip->addFromString($path, $xml)) {
            throw new RuntimeException('Bagian workbook Excel tidak dapat disimpan.');
        }
    }

    private function requireExtensions(): void
    {
        abort_unless(class_exists(ZipArchive::class) && class_exists(DOMDocument::class) && class_exists(XMLWriter::class),
            503, 'Server memerlukan ekstensi PHP zip, dom, dan xmlwriter untuk Excel.');
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
