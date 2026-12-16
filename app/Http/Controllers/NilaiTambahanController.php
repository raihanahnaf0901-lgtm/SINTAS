<?php

namespace App\Http\Controllers;

use App\Models\KelasMapel;
use App\Models\NilaiTambahan;
use App\Services\AcademicAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class NilaiTambahanController extends Controller
{
    public function index(Request $request, KelasMapel $kelasMapel): JsonResponse
    {
        Gate::authorize('viewRekap', $kelasMapel);
        $grades = NilaiTambahan::query()->where('kelas_mapel_id', $kelasMapel->id)
            ->whereIn('siswa_id', $kelasMapel->anggota()->where('status', 'diterima')->select('siswa_id'))
            ->with('siswa:id,nama_lengkap,nis')->latest('id');

        if ($request->user()->role === 'siswa') {
            $grades->where('siswa_id', $request->user()->siswa->id);
        }

        return response()->json(['data' => $grades->paginate(50)]);
    }

    public function store(Request $request, KelasMapel $kelasMapel, AcademicAccess $access): JsonResponse
    {
        return $this->save($request, $kelasMapel, $access);
    }

    public function update(Request $request, KelasMapel $kelasMapel, NilaiTambahan $nilaiTambahan, AcademicAccess $access): JsonResponse
    {
        abort_unless($nilaiTambahan->kelas_mapel_id === $kelasMapel->id, 404);

        return $this->save($request, $kelasMapel, $access, $nilaiTambahan);
    }

    private function save(Request $request, KelasMapel $kelasMapel, AcademicAccess $access, ?NilaiTambahan $grade = null): JsonResponse
    {
        Gate::authorize('manageAcademic', $kelasMapel);
        $data = $request->validate(['siswa_id' => ['required', 'integer', 'min:1'], ...NilaiTambahan::scoreRules()]);
        $saved = $access->write($kelasMapel, function (KelasMapel $kelas) use ($request, $data, $grade): NilaiTambahan {
            if (! $kelas->anggota()->where('siswa_id', $data['siswa_id'])->where('status', 'diterima')->exists()) {
                throw ValidationException::withMessages(['siswa_id' => 'Siswa belum diterima di kelas ini.']);
            }

            $duplicate = NilaiTambahan::query()->where('kelas_mapel_id', $kelas->id)
                ->where('siswa_id', $data['siswa_id'])->where('jenis', $data['jenis'])
                ->where('judul_key', NilaiTambahan::titleKey($data['judul']))
                ->when($grade, fn ($query) => $query->whereKeyNot($grade->id))->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['judul' => 'Penilaian dengan judul dan jenis ini sudah tersedia untuk siswa tersebut. Pilih Edit untuk memperbarui.']);
            }

            $record = $grade === null ? new NilaiTambahan : NilaiTambahan::query()->findOrFail($grade->id);
            $record->fill([
                ...$data, 'kelas_mapel_id' => $kelas->id, 'dinilai_oleh' => $request->user()->guru->id,
                'bobot' => $data['bobot'] ?? null, 'catatan' => $data['catatan'] ?? null, 'sumber' => $record->sumber ?? 'manual',
            ])->save();

            return $record->load('siswa:id,nama_lengkap,nis');
        });

        return response()->json(['data' => $saved], $grade === null ? 201 : 200);
    }
}
