<?php

namespace App\Http\Controllers;

use App\Models\KelasMapel;
use App\Policies\KelasMapelPolicy;
use App\Services\LearningData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SubjectController extends Controller
{
    public function index(Request $request, LearningData $learning): Response
    {
        return Inertia::render('Subjects', ['subjects' => $learning->subjects($request->user())]);
    }

    public function show(Request $request, string $subject, LearningData $learning, KelasMapelPolicy $policy, string $section = 'tugas'): Response
    {
        $kelas = KelasMapel::query()->findOrFail($subject);
        Gate::authorize('view', $kelas);
        $user = $request->user();
        $viewGrades = $user->can('viewRekap', $kelas);
        $canUpdate = $user->can('update', $kelas);
        $permissions = [
            'manageAcademic' => $user->can('manageAcademic', $kelas),
            'createTask' => $user->can('createTask', $kelas),
            'createAnnouncement' => $user->can('createAnnouncement', $kelas),
            'deleteClass' => $user->can('delete', $kelas),
            'classRole' => $policy->classTeacherRole($user, $kelas),
            'teacherId' => $user->guru?->id,
            'reviewMembers' => $user->can('reviewMembers', $kelas),
            'update' => $canUpdate,
            'viewAllSubmissions' => $canUpdate,
            'submit' => $kelas->status === 'aktif' && $user->can('submit', $kelas),
            'viewRekap' => $viewGrades,
            'viewGrades' => $viewGrades,
            'isTeacher' => $user->role === 'guru',
        ];
        abort_if($section === 'anggota' && ! $permissions['isTeacher'], 403);
        abort_if($section === 'pengaturan' && ! $permissions['update'], 403);
        abort_if(in_array($section, ['nilai', 'rekap'], true) && ! $viewGrades, 403);

        return Inertia::render('SubjectTasks', [
            'kelasMapel' => $kelas->load(['mapel', 'pembuat:id,nama_lengkap,gelar']),
            'permissions' => $permissions, 'section' => $section,
            'subject' => ['slug' => (string) $kelas->id, 'name' => $kelas->nama_kelas_mapel, 'icon' => 'book',
                'teacher' => $kelas->pembuat->nama_lengkap],
            'tasks' => $learning->tasks($request->user(), $kelas),
        ]);
    }
}
