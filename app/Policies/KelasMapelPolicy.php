<?php

namespace App\Policies;

use App\Models\KelasMapel;
use App\Models\Sekolah;
use App\Models\Tugas;
use App\Models\User;
use App\Services\SchoolContext;

class KelasMapelPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->status === 'aktif' && match ($user->role) {
            'siswa' => $user->siswa !== null,
            'guru' => $user->guru !== null,
            default => false,
        };
    }

    public function create(User $user, ?Sekolah $sekolah = null): bool
    {
        if ($user->status !== 'aktif' || $user->role !== 'guru' || $user->guru === null) {
            return false;
        }
        $school = $sekolah ?? app(SchoolContext::class)->school(request());

        return $school === null || ($school->status === 'aktif' && $user->guru->sekolahAktif($school->id) !== null);
    }

    public function view(User $user, KelasMapel $kelas): bool
    {
        return KelasMapel::query()->whereKey($kelas->id)->accessibleTo($user)->exists();
    }

    public function manageSchoolReferences(User $user): bool
    {
        $school = app(SchoolContext::class)->school(request());

        return $school !== null && $this->create($user, $school)
            && ($user->isSchoolAdmin($school) || $user->guru->jenisDiSekolah($school->id) === 'guru_mapel');
    }

    public function manageAcademic(User $user, KelasMapel $kelas): bool
    {
        return $kelas->status === 'aktif' && $this->classTeacherRole($user, $kelas) === 'guru_pengajar';
    }

    public function classTeacherRole(User $user, KelasMapel $kelas): ?string
    {
        if ($user->role !== 'guru' || $user->guru === null || ! $this->view($user, $kelas)) {
            return null;
        }

        if ($user->guru->id === $kelas->guru_pembuat_id) {
            return 'guru_pengajar';
        }
        if ($this->administersSchool($user, $kelas)) {
            return null;
        }

        return $kelas->whitelist()->where('guru_id', $user->guru->id)->where('status', 'aktif')->exists()
            ? 'guru_piket' : null;
    }

    public function createTask(User $user, KelasMapel $kelas): bool
    {
        return $kelas->status === 'aktif' && $this->classTeacherRole($user, $kelas) !== null;
    }

    public function createAnnouncement(User $user, KelasMapel $kelas): bool
    {
        return $this->createTask($user, $kelas);
    }

    public function manageTask(User $user, KelasMapel $kelas, Tugas $tugas): bool
    {
        return $kelas->id === $tugas->kelas_mapel_id && ! $tugas->trashed() && $this->createTask($user, $kelas)
            && ($user->guru->id === $kelas->guru_pembuat_id || $user->guru->id === $tugas->guru_id);
    }

    public function viewTaskSubmissions(User $user, KelasMapel $kelas, Tugas $tugas): bool
    {
        if ($kelas->id !== $tugas->kelas_mapel_id || $tugas->trashed() || ! $this->view($user, $kelas)) {
            return false;
        }

        return $user->role === 'siswa' || $this->administersSchool($user, $kelas)
            || $user->guru?->id === $kelas->guru_pembuat_id || $user->guru?->id === $tugas->guru_id;
    }

    public function update(User $user, KelasMapel $kelas): bool
    {
        return $this->view($user, $kelas) && ($this->administersSchool($user, $kelas)
            || ($user->role === 'guru' && $user->guru?->id === $kelas->guru_pembuat_id));
    }

    public function delete(User $user, KelasMapel $kelas): bool
    {
        return $this->manageAcademic($user, $kelas);
    }

    public function reviewMembers(User $user, KelasMapel $kelas): bool
    {
        return $kelas->status === 'aktif' && $this->update($user, $kelas);
    }

    public function submit(User $user, KelasMapel $kelas): bool
    {
        return $user->role === 'siswa' && $this->view($user, $kelas);
    }

    public function viewRekap(User $user, KelasMapel $kelas): bool
    {
        return $this->view($user, $kelas) && ($user->role === 'siswa'
            || ($user->role === 'guru' && $user->guru?->id === $kelas->guru_pembuat_id));
    }

    private function administersSchool(User $user, KelasMapel $kelas): bool
    {
        return $kelas->sekolah_id !== null && $user->isSchoolAdmin($kelas->sekolah);
    }
}
