<?php

namespace App\Services;

use App\Models\KonfigurasiRekap;
use App\Models\NilaiTambahan;
use App\Models\Penilaian;
use App\Models\Siswa;
use Illuminate\Support\Collection;

class RekapNilai
{
    public function calculate(KonfigurasiRekap $config, Collection $students): Collection
    {
        $studentIds = $students->pluck('id');
        $kelas = $config->kelasMapel;
        $activeTasks = $kelas->tugas()->pluck('id');
        $targets = [
            'tugas' => $kelas->tugas()->withTrashed()->pluck('id'),
            'UH' => $kelas->ujian()->where('jenis_ujian', 'UH')->pluck('id'),
            'US' => $kelas->ujian()->where('jenis_ujian', 'US')->pluck('id'),
        ];
        $grades = Penilaian::query()->whereIn('siswa_id', $studentIds)->where(fn ($q) => $q
            ->whereIn('tugas_id', $targets['tugas'])->orWhereIn('ujian_id', $targets['UH']->merge($targets['US'])))
            ->with(['tugas:id,judul,deleted_at', 'ujian:id,judul,jenis_ujian'])->orderBy('id')->get()->groupBy('siswa_id');
        $additional = NilaiTambahan::query()->where('kelas_mapel_id', $kelas->id)
            ->whereIn('siswa_id', $studentIds)->orderBy('id')->get()->groupBy('siswa_id');
        $config->load(['komponen.nilaiManual' => fn ($q) => $q->whereIn('siswa_id', $studentIds)]);

        return $students->map(function (Siswa $siswa) use ($config, $targets, $activeTasks, $grades, $additional): array {
            $studentGrades = $grades->get($siswa->id, collect());
            $studentAdditional = $additional->get($siswa->id, collect());
            $details = $studentGrades->map(fn (Penilaian $grade) => [
                'judul' => $grade->tugas?->judul ?? $grade->ujian->judul,
                'jenis' => $grade->tugas_id !== null ? 'tugas' : $grade->ujian->jenis_ujian,
                'sumber' => 'sintas', 'nilai' => (float) $grade->nilai,
                'bobot' => null, 'catatan' => $grade->catatan, 'diarsipkan' => $grade->tugas?->trashed() ?? false,
            ])->concat($studentAdditional->map(fn (NilaiTambahan $grade) => [
                'judul' => $grade->judul, 'jenis' => $grade->jenis, 'sumber' => $grade->sumber,
                'nilai' => (float) $grade->nilai, 'bobot' => $grade->bobot === null ? null : (float) $grade->bobot,
                'catatan' => $grade->catatan,
            ]));

            $parts = $config->komponen->map(function ($part) use ($siswa, $targets, $activeTasks, $studentGrades, $studentAdditional): array {
                $record = null;
                if ($part->metode === 'manual') {
                    $record = $part->nilaiManual->firstWhere('siswa_id', $siswa->id);
                    $value = $record ? (float) $record->nilai : null;
                    $complete = $record !== null;
                } else {
                    $key = $part->jenis === 'tugas' ? 'tugas_id' : 'ujian_id';
                    $selected = $studentGrades->whereIn($key, $targets[$part->jenis]);
                    $extra = $studentAdditional->where('jenis', $part->jenis);
                    $weight = $selected->count() + $extra->sum(fn (NilaiTambahan $grade) => (float) ($grade->bobot ?? 1));
                    $sum = $selected->sum('nilai') + $extra->sum(fn (NilaiTambahan $grade) => (float) $grade->nilai * (float) ($grade->bobot ?? 1));
                    $value = $weight > 0 ? $sum / $weight : null;
                    $requiredTargets = $part->jenis === 'tugas' ? $activeTasks : $targets[$part->jenis];
                    $complete = $value !== null && $requiredTargets->diff($selected->pluck($key))->isEmpty();
                }

                return ['id' => $part->id, 'jenis' => $part->jenis, 'metode' => $part->metode,
                    'bobot' => (float) $part->bobot, 'nilai' => $value === null ? null : round($value, 2), 'catatan' => $record?->catatan,
                    'kontribusi' => $value === null ? null : $value * (float) $part->bobot / 100,
                    'lengkap' => (float) $part->bobot === 0.0 || $complete];
            });
            $details = $details->concat($parts->where('metode', 'manual')->whereNotNull('nilai')->map(fn (array $part) => [
                'judul' => 'Nilai komponen '.$part['jenis'], 'jenis' => $part['jenis'], 'sumber' => 'manual',
                'nilai' => $part['nilai'], 'bobot' => null, 'catatan' => $part['catatan'],
            ]));
            $complete = $parts->isNotEmpty() && $parts->every(fn ($part) => $part['lengkap']);

            return ['siswa_id' => $siswa->id, 'nama_lengkap' => $siswa->nama_lengkap, 'nis' => $siswa->nis,
                'komponen' => $parts, 'rincian_nilai' => $details->values(), 'lengkap' => $complete,
                'nilai_akhir' => $complete ? round($parts->sum('kontribusi'), 2) : null];
        });
    }
}
