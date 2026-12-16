<?php

namespace App\Http\Controllers;

use App\Models\KelasMapel;
use App\Models\KonfigurasiRekap;
use App\Services\AcademicAccess;
use App\Services\ImportNilaiExcel;
use App\Services\RekapNilai;
use App\Services\XlsxNilai;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RekapExcelController extends Controller
{
    public function __construct(private XlsxNilai $xlsx, private ImportNilaiExcel $importer) {}

    public function template(KelasMapel $kelasMapel): BinaryFileResponse
    {
        Gate::authorize('manageAcademic', $kelasMapel);
        $rows = [XlsxNilai::HEADERS];
        $students = $this->importer->students($kelasMapel);
        if ($students->count() <= XlsxNilai::MAX_ROWS) {
            foreach ($students as $student) {
                $rows[] = [$student->nis, (string) $student->id, null, null, null, null, null];
            }
        }

        return $this->download(['Nilai' => $rows], 'template-nilai-kelas-'.$kelasMapel->id.'.xlsx');
    }

    public function preview(Request $request, KelasMapel $kelasMapel): JsonResponse
    {
        Gate::authorize('manageAcademic', $kelasMapel);
        $data = $request->validate(['file' => ['required', 'file', 'extensions:xlsx', 'max:5120']], [
            'file.required' => 'Pilih file Excel terlebih dahulu.',
            'file.file' => 'Unggahan bukan file yang valid.',
            'file.extensions' => 'Pilih workbook Excel .xlsx.',
            'file.max' => 'File Excel maksimal 5 MB.',
        ]);

        return response()->json(['data' => $this->importer->preview($kelasMapel, $request->user()->id, $data['file']->getPathname())]);
    }

    public function confirm(Request $request, KelasMapel $kelasMapel, AcademicAccess $access): JsonResponse
    {
        Gate::authorize('manageAcademic', $kelasMapel);
        $data = $request->validate([
            'token' => ['required', 'string', 'size:48', 'alpha_num:ascii'],
            'mode' => ['required', Rule::in(['skip', 'update'])],
        ]);
        $user = $request->user();
        $counts = $access->write($kelasMapel, fn (KelasMapel $kelas) => $this->importer->confirm(
            $kelas, $user->id, $user->guru->id, $data['token'], $data['mode'],
        ));
        $this->importer->forget($kelasMapel, $user->id, $data['token']);

        return response()->json(['data' => $counts]);
    }

    public function export(Request $request, KelasMapel $kelasMapel, KonfigurasiRekap $rekap, RekapNilai $calculator): BinaryFileResponse
    {
        abort_unless($rekap->kelas_mapel_id === $kelasMapel->id, 404);
        Gate::authorize('viewRekap', $kelasMapel);
        abort_unless($request->user()->role === 'guru' && $request->user()->guru?->id === $kelasMapel->guru_pembuat_id, 403);
        $result = $calculator->calculate($rekap, $this->importer->students($kelasMapel));
        $components = $rekap->komponen->map(fn ($part) => $part->jenis.' ('.(float) $part->bobot.'%)')->all();
        $summary = [['NIS', 'Nama siswa', ...$components, 'Nilai akhir', 'Status']];
        $details = [['NIS', 'Nama siswa', 'Judul', 'Jenis', 'Sumber', 'Nilai', 'Bobot', 'Catatan', 'Status tugas']];
        foreach ($result as $student) {
            $summary[] = [
                $student['nis'], $student['nama_lengkap'], ...$student['komponen']->pluck('nilai')->all(),
                $student['nilai_akhir'], $student['lengkap'] ? 'Lengkap' : 'Belum lengkap',
            ];
            foreach ($student['rincian_nilai'] as $grade) {
                $details[] = [$student['nis'], $student['nama_lengkap'], $grade['judul'], $grade['jenis'],
                    match ($grade['sumber']) {
                        'manual' => 'Manual',
                        'excel' => 'Impor Excel',
                        default => 'SINTAS',
                    },
                    $grade['nilai'], $grade['bobot'], $grade['catatan'], ($grade['diarsipkan'] ?? false) ? 'Diarsipkan' : null,
                ];
            }
        }

        return $this->download(['Rekap' => $summary, 'Rincian nilai' => $details], 'rekap-kelas-'.$kelasMapel->id.'-'.$rekap->id.'.xlsx');
    }

    private function download(array $sheets, string $name): BinaryFileResponse
    {
        return response()->download($this->xlsx->write($sheets), $name, [
            'Content-Type' => XlsxNilai::MIME, 'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }
}
