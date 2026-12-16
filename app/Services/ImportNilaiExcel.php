<?php

namespace App\Services;

use App\Models\KelasMapel;
use App\Models\NilaiTambahan;
use App\Models\Siswa;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ImportNilaiExcel
{
    public function __construct(private XlsxNilai $xlsx) {}

    public function preview(KelasMapel $kelas, int $userId, string $path): array
    {
        $grid = $this->xlsx->read($path);
        $students = $this->students($kelas);
        $byId = $students->keyBy('id');
        $byNis = $students->whereNotNull('nis')->keyBy('nis');
        $rows = [];
        $errors = [];
        $seen = [];
        foreach ($grid as $number => [$nis, $studentId, $title, $kind, $score, $weight, $note]) {
            if (collect([$title, $kind, $score, $weight, $note])->every(fn ($value) => blank($value))) {
                continue;
            }
            $nis = trim((string) $nis);
            $studentId = trim((string) $studentId);
            $student = $studentId === '' ? $byNis->get($nis) : $byId->get($studentId);
            if ($student === null || ($nis !== '' && $nis !== $student->nis)) {
                $errors[] = ['row' => $number, 'message' => 'NIS atau ID siswa tidak cocok dengan anggota kelas ini.'];

                continue;
            }
            $title = Str::squish((string) $title);
            $kind = strtoupper(trim((string) $kind));
            $validator = Validator::make([
                'judul' => $title, 'jenis' => $kind === 'TUGAS' ? 'tugas' : $kind,
                'nilai' => $this->decimal($score), 'bobot' => $this->decimal($weight),
                'catatan' => filled($note) ? trim($note) : null,
            ], NilaiTambahan::scoreRules(), [
                'judul.required' => 'Judul penilaian wajib diisi.',
                'judul.max' => 'Judul penilaian maksimal 255 karakter.',
                'jenis.required' => 'Jenis penilaian wajib diisi.',
                'jenis.in' => 'Jenis penilaian harus tugas, UH, atau US.',
                'nilai.required' => 'Nilai wajib diisi.',
                'nilai.numeric' => 'Nilai harus berupa angka.',
                'nilai.between' => 'Nilai harus antara 0 dan 100.',
                'nilai.decimal' => 'Nilai maksimal 2 angka desimal.',
                'bobot.numeric' => 'Bobot harus berupa angka.',
                'bobot.between' => 'Bobot harus lebih dari 0 dan maksimal 100.',
                'bobot.decimal' => 'Bobot maksimal 2 angka desimal.',
                'catatan.max' => 'Catatan maksimal 1000 karakter.',
            ]);
            if ($validator->fails()) {
                $errors[] = ['row' => $number, 'message' => $validator->errors()->first()];

                continue;
            }
            $data = $validator->validated();
            $row = ['row' => $number, 'siswa_id' => $student->id, 'nama_lengkap' => $student->nama_lengkap,
                'nis' => $student->nis, ...$data, 'nilai' => (float) $data['nilai'],
                'bobot' => $data['bobot'] === null ? null : (float) $data['bobot']];
            $key = $this->key($row['siswa_id'], $row['jenis'], NilaiTambahan::titleKey($row['judul']));
            if (isset($seen[$key])) {
                $errors[] = ['row' => $number, 'message' => 'Penilaian ini duplikat dari baris '.$seen[$key].'.'];

                continue;
            }
            $seen[$key] = $number;
            $rows[$key] = $row;
        }

        if ($rows === [] && $errors === []) {
            throw ValidationException::withMessages(['file' => 'Belum ada nilai yang diisi di workbook.']);
        }

        $existing = $this->existing($kelas, array_values($rows));
        $snapshots = [];
        foreach ($rows as $key => &$row) {
            $grade = $existing->get($key);
            $row['existing'] = $grade?->only(['id', 'nilai', 'bobot', 'catatan', 'sumber']);
            $snapshots[$key] = $this->snapshot($grade);
        }
        unset($row);

        $token = null;
        if ($errors === []) {
            $token = Str::random(48);
            Cache::put($this->cacheKey($kelas, $userId, $token), ['rows' => $rows, 'snapshots' => $snapshots], now()->addMinutes(15));
        }

        return ['rows' => array_values($rows), 'errors' => $errors, 'token' => $token];
    }

    public function confirm(KelasMapel $kelas, int $userId, int $teacherId, string $token, string $mode): array
    {
        $batch = Cache::get($this->cacheKey($kelas, $userId, $token));
        if (! is_array($batch)) {
            throw ValidationException::withMessages(['token' => 'Pratinjau sudah berakhir. Unggah file kembali.']);
        }

        $rows = $batch['rows'];
        $studentIds = array_unique(array_column($rows, 'siswa_id'));
        $students = $this->students($kelas, $studentIds)->keyBy('id');
        $existing = $this->existing($kelas, array_values($rows));
        foreach ($rows as $key => $row) {
            $student = $students->get($row['siswa_id']);
            if ($student === null || $student->nis !== $row['nis'] || $this->snapshot($existing->get($key)) !== $batch['snapshots'][$key]) {
                throw ValidationException::withMessages(['token' => 'Anggota atau nilai kelas berubah sejak pratinjau. Unggah file kembali.']);
            }
        }

        $counts = ['inserted' => 0, 'updated' => 0, 'skipped' => 0];
        foreach ($rows as $key => $row) {
            $grade = $existing->get($key);
            if ($grade !== null && $mode === 'skip') {
                $counts['skipped']++;

                continue;
            }
            $data = ['kelas_mapel_id' => $kelas->id, 'siswa_id' => $row['siswa_id'], 'judul' => $row['judul'],
                'jenis' => $row['jenis'], 'nilai' => $row['nilai'], 'bobot' => $row['bobot'], 'catatan' => $row['catatan'],
                'sumber' => 'excel', 'dinilai_oleh' => $teacherId];
            if ($grade !== null) {
                $grade->update($data);
                $counts['updated']++;
            } else {
                NilaiTambahan::query()->create($data);
                $counts['inserted']++;
            }
        }

        return $counts;
    }

    public function forget(KelasMapel $kelas, int $userId, string $token): void
    {
        Cache::forget($this->cacheKey($kelas, $userId, $token));
    }

    public function students(KelasMapel $kelas, ?array $ids = null): Collection
    {
        return Siswa::query()->whereIn('id', $kelas->anggota()->where('status', 'diterima')->select('siswa_id'))
            ->when($ids !== null, fn ($query) => $query->whereKey($ids))
            ->orderBy('nama_lengkap')->orderBy('id')->get(['id', 'nama_lengkap', 'nis']);
    }

    private function existing(KelasMapel $kelas, array $rows): Collection
    {
        return NilaiTambahan::query()->where('kelas_mapel_id', $kelas->id)
            ->whereIn('siswa_id', array_unique(array_column($rows, 'siswa_id')))
            ->whereIn('judul_key', array_unique(array_map(fn ($row) => NilaiTambahan::titleKey($row['judul']), $rows)))
            ->get()->keyBy(fn (NilaiTambahan $grade) => $this->key($grade->siswa_id, $grade->jenis, $grade->judul_key));
    }

    private function decimal(?string $value): ?string
    {
        return blank($value) ? null : str_replace(',', '.', trim($value));
    }

    private function key(int $student, string $kind, string $titleKey): string
    {
        return $student.':'.$kind.':'.$titleKey;
    }

    private function snapshot(?NilaiTambahan $grade): ?string
    {
        return $grade === null ? null : hash('sha256', serialize($grade->getAttributes()));
    }

    private function cacheKey(KelasMapel $kelas, int $userId, string $token): string
    {
        return 'import-nilai:'.$kelas->id.':'.$userId.':'.$token;
    }
}
