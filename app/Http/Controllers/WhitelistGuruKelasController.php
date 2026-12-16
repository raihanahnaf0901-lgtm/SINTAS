<?php

namespace App\Http\Controllers;

use App\Models\Guru;
use App\Models\KelasMapel;
use App\Models\Notifikasi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WhitelistGuruKelasController extends Controller
{
    public function index(KelasMapel $kelasMapel): JsonResponse
    {
        Gate::authorize('view', $kelasMapel);
        $entries = $kelasMapel->whitelist()->with([
            'guru:id,nama_lengkap,jenis_guru',
            'guru.keanggotaanSekolah' => fn ($q) => $q->where('sekolah_id', $kelasMapel->sekolah_id)->where('status', 'diterima'),
        ])->get();
        foreach ($entries as $entry) {
            $entry->guru->jenis_guru = $entry->guru->keanggotaanSekolah->first()?->jenis_guru ?? $entry->guru->jenis_guru;
            $entry->guru->unsetRelation('keanggotaanSekolah');
        }
        $admin = $kelasMapel->sekolah?->admin;
        $implicitAdmin = $admin?->user?->isSchoolAdmin($kelasMapel->sekolah) ? $admin : null;

        return response()->json([
            'data' => $entries->reject(fn ($entry) => $entry->guru_id === $implicitAdmin?->id
                && $entry->guru_id !== $kelasMapel->guru_pembuat_id)->values()->map(fn ($entry): array => [
                    ...$entry->toArray(), 'role_kelas' => $entry->guru_id === $kelasMapel->guru_pembuat_id ? 'guru_pengajar' : 'guru_piket',
                ]),
            'implicit_admin' => $implicitAdmin?->only(['id', 'nama_lengkap']),
        ]);
    }

    public function store(Request $request, KelasMapel $kelasMapel): JsonResponse
    {
        Gate::authorize('reviewMembers', $kelasMapel);
        $data = $request->validate([
            'guru_id' => ['required_without:email', 'prohibits:email', 'nullable', 'integer', 'exists:guru,id'],
            'email' => ['required_without:guru_id', 'prohibits:guru_id', 'nullable', 'email', 'max:255'],
            'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
        ]);
        $entry = DB::transaction(function () use ($request, $kelasMapel, $data) {
            $email = isset($data['email']) ? Str::lower($data['email']) : null;
            $targetId = $data['guru_id'] ?? Guru::query()->whereHas('user', fn ($user) => $user->where('email', $email)
                ->where('role', 'guru')->where('status', 'aktif'))->value('id');
            if ($targetId === null) {
                throw ValidationException::withMessages(['email' => 'Akun guru aktif tidak ditemukan.']);
            }

            $actingGuruId = $request->user()->guru->id;
            $teachers = Guru::query()->with('user')->whereKey([$actingGuruId, $targetId])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($teachers->has($actingGuruId) && $teachers->has($targetId), 404);
            $request->user()->setRelation('guru', $teachers->get($actingGuruId));
            $kelas = KelasMapel::query()->lockForUpdate()->findOrFail($kelasMapel->id);
            Gate::authorize('reviewMembers', $kelas);
            if ((int) $targetId === $kelas->guru_pembuat_id && $data['status'] !== 'aktif') {
                throw ValidationException::withMessages(['status' => 'Pemilik kelas harus tetap aktif dalam whitelist.']);
            }
            $guru = $teachers->get($targetId);
            $lookupKey = $email === null ? 'guru_id' : 'email';
            if ((int) $targetId !== $kelas->guru_pembuat_id && $kelas->sekolah_id !== null
                && $guru->user?->isSchoolAdmin($kelas->sekolah)) {
                throw ValidationException::withMessages([$data['status'] === 'aktif' ? $lookupKey : 'status' => 'Admin sekolah sudah memiliki akses melalui sekolah.']);
            }
            if ($email !== null && $guru->user?->email !== $email) {
                throw ValidationException::withMessages(['email' => 'Akun guru aktif tidak ditemukan.']);
            }
            if ($data['status'] === 'aktif' && ($guru->user?->status !== 'aktif' || $guru->user?->role !== 'guru')) {
                throw ValidationException::withMessages([$lookupKey => 'Akun guru harus aktif.']);
            }
            if ($data['status'] === 'aktif' && $kelas->sekolah_id !== null && $guru->sekolahAktif($kelas->sekolah_id) === null) {
                throw ValidationException::withMessages([$lookupKey => 'Guru harus sudah diterima di sekolah yang sama.']);
            }

            $entry = $kelas->whitelist()->updateOrCreate(['guru_id' => $guru->id], [
                'status' => $data['status'], 'ditambahkan_oleh' => $request->user()->guru->id,
            ]);
            if ($entry->status === 'aktif' && $guru->id !== $kelas->guru_pembuat_id
                && ($entry->wasRecentlyCreated || $entry->wasChanged('status'))) {
                Notifikasi::query()->create(['user_id' => $guru->user_id, 'judul' => 'Undangan Guru Piket',
                    'pesan' => 'Anda diundang menjadi Guru Piket di '.$kelas->nama_kelas_mapel,
                    'tipe' => 'undangan_guru', 'data' => ['kelas_mapel_id' => $kelas->id]]);
            }

            return $entry;
        });

        return response()->json(['data' => $entry]);
    }
}
