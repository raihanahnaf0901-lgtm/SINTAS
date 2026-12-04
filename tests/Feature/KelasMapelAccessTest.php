<?php

namespace Tests\Feature;

use App\Models\AnggotaKelas;
use App\Models\Guru;
use App\Models\KelasMapel;
use App\Models\Mapel;
use App\Models\Siswa;
use App\Models\Tugas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KelasMapelAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_creates_class_without_preexisting_schedule_and_can_edit_code(): void
    {
        $guru = Guru::factory()->inSchool()->create();
        $mapel = Mapel::factory()->create();
        $id = $this->actingAs($guru->user)->postJson('/api/v1/kelas-mapel', [
            'mapel_id' => $mapel->id, 'nama_kelas_mapel' => 'Matematika X', 'kode_kelas' => 'mtk-123456',
            'guru_pembuat_id' => 999,
        ])->assertCreated()->assertJsonPath('data.mapel_id', $mapel->id)
            ->assertJsonPath('data.guru_pembuat_id', $guru->id)->json('data.id');
        $kelas = KelasMapel::findOrFail($id);
        $this->assertNotSame('MTK-123456', $kelas->kode_kelas);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{10}$/', $kelas->kode_kelas);
        $oldToken = $kelas->invite_token;
        $this->patchJson('/api/v1/kelas-mapel/'.$id, ['kode_kelas' => 'MTK-BARU', 'regenerate_invite' => true])
            ->assertOk()->assertJsonPath('data.kode_kelas', 'MTK-BARU');
        $this->assertNotSame($oldToken, $kelas->fresh()->invite_token);
        $this->getJson('/kelas-mapel/undangan/'.$oldToken)->assertNotFound();
    }

    public function test_teacher_creates_class_with_only_name_and_description_and_student_can_request_to_join(): void
    {
        $guru = Guru::factory()->inSchool()->create();
        $student = Siswa::factory()->create();
        $response = $this->actingAs($guru->user)->postJson('/api/v1/kelas-mapel', [
            'nama_kelas_mapel' => 'PIPAS X PPLG', 'deskripsi' => 'Ruang belajar PIPAS.',
            'kode_kelas' => 'KODE-MANUAL', 'invite_token' => 'token-manual', 'guru_pembuat_id' => 999,
        ])->assertCreated()->assertJsonPath('data.mapel.nama_mapel', 'PIPAS X PPLG')
            ->assertJsonPath('data.deskripsi', 'Ruang belajar PIPAS.')
            ->assertJsonPath('data.guru_pembuat_id', $guru->id);
        $kelas = KelasMapel::findOrFail($response->json('data.id'));
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{10}$/', $kelas->kode_kelas);
        $this->assertNotSame('KODE-MANUAL', $kelas->kode_kelas);
        $this->assertNotSame('token-manual', $kelas->invite_token);
        $this->assertDatabaseHas('mapel', ['id' => $kelas->mapel_id, 'nama_mapel' => 'PIPAS X PPLG']);
        $this->assertDatabaseHas('whitelist_guru_kelas', ['kelas_mapel_id' => $kelas->id, 'guru_id' => $guru->id, 'status' => 'aktif']);
        $this->getJson($response->json('data.link_undangan'))->assertOk()->assertJsonPath('data.mapel_id', $kelas->mapel_id);

        $memberId = $this->actingAs($student->user)->postJson('/api/v1/kelas-mapel/gabung', [
            'mapel_id' => $kelas->mapel_id, 'kode_kelas' => $response->json('data.kode_kelas'),
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->getJson('/api/v1/kelas-mapel/'.$kelas->id)->assertForbidden();
        $this->actingAs($guru->user)->patchJson('/api/v1/kelas-mapel/'.$kelas->id.'/anggota/'.$memberId, ['status' => 'diterima'])->assertOk();
        $this->actingAs($student->user)->getJson('/api/v1/kelas-mapel/'.$kelas->id)->assertOk();
    }

    public function test_same_class_name_reuses_subject_but_gets_a_different_generated_code(): void
    {
        $guru = Guru::factory()->inSchool()->create();
        $mapel = Mapel::factory()->create(['nama_mapel' => 'PIPAS X PPLG']);
        $this->actingAs($guru->user);
        $first = $this->postJson('/api/v1/kelas-mapel', ['nama_kelas_mapel' => 'PIPAS X PPLG'])
            ->assertCreated()->assertJsonPath('data.mapel_id', $mapel->id);
        $second = $this->postJson('/api/v1/kelas-mapel', ['nama_kelas_mapel' => 'PIPAS X PPLG', 'mapel_id' => null])
            ->assertCreated()->assertJsonPath('data.mapel_id', $mapel->id);

        $this->assertDatabaseCount('mapel', 1);
        $this->assertDatabaseCount('kelas_mapel', 2);
        $this->assertNotSame($first->json('data.kode_kelas'), $second->json('data.kode_kelas'));
    }

    public function test_invalid_class_name_creates_neither_class_nor_subject(): void
    {
        $guru = Guru::factory()->inSchool()->create();
        $this->actingAs($guru->user)->postJson('/api/v1/kelas-mapel', ['nama_kelas_mapel' => '   '])
            ->assertUnprocessable()->assertJsonValidationErrors('nama_kelas_mapel');
        $this->assertDatabaseCount('mapel', 0);
        $this->assertDatabaseCount('kelas_mapel', 0);
    }

    public function test_student_is_locked_out_until_owner_approves(): void
    {
        $kelas = KelasMapel::factory()->create();
        $student = Siswa::factory()->create();
        Tugas::factory()->create(['kelas_mapel_id' => $kelas->id]);
        $this->actingAs($student->user);
        $this->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonPath('data.summaries.0.total', 0)->assertJsonCount(0, 'data.subjects');
        $id = $this->postJson('/api/v1/kelas-mapel/gabung', [
            'mapel_id' => $kelas->mapel_id, 'kode_kelas' => strtolower($kelas->kode_kelas),
            'status' => 'diterima', 'approved_by' => $kelas->guru_pembuat_id,
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->getJson('/api/v1/kelas-mapel/'.$kelas->id)->assertForbidden();
        $this->getJson('/api/v1/kelas-mapel/'.$kelas->id.'/tugas')->assertForbidden();
        $this->actingAs($kelas->pembuat->user)->patchJson('/api/v1/kelas-mapel/'.$kelas->id.'/anggota/'.$id, ['status' => 'diterima'])->assertOk();
        $this->actingAs($student->user)->getJson('/api/v1/kelas-mapel/'.$kelas->id)->assertOk()
            ->assertJsonMissingPath('data.invite_token')->assertJsonMissingPath('data.kode_kelas');
        $this->getJson('/api/v1/dashboard')->assertJsonPath('data.summaries.0.total', 1)->assertJsonCount(1, 'data.subjects');
    }

    public function test_link_join_also_waits_and_requires_matching_subject(): void
    {
        $kelas = KelasMapel::factory()->create();
        $student = Siswa::factory()->create();
        $this->actingAs($student->user)->postJson('/api/v1/kelas-mapel/gabung', [
            'mapel_id' => Mapel::factory()->create()->id, 'invite_token' => $kelas->invite_token,
        ])->assertUnprocessable();
        $this->postJson('/api/v1/kelas-mapel/gabung', [
            'mapel_id' => $kelas->mapel_id, 'invite_token' => $kelas->invite_token,
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.join_method', 'link');
        $this->getJson('/api/v1/kelas-mapel/'.$kelas->id.'/tugas')->assertForbidden();
    }

    public function test_duplicate_join_is_rejected_but_rejected_student_can_request_again(): void
    {
        $kelas = KelasMapel::factory()->create();
        $student = Siswa::factory()->create();
        $data = ['mapel_id' => $kelas->mapel_id, 'kode_kelas' => $kelas->kode_kelas];
        $this->actingAs($student->user)->postJson('/api/v1/kelas-mapel/gabung', $data)->assertCreated();
        $this->postJson('/api/v1/kelas-mapel/gabung', $data)->assertUnprocessable();
        $member = AnggotaKelas::sole();
        $this->actingAs($kelas->pembuat->user)->patchJson('/api/v1/kelas-mapel/'.$kelas->id.'/anggota/'.$member->id, ['status' => 'ditolak'])->assertOk();
        $this->actingAs($student->user)->postJson('/api/v1/kelas-mapel/gabung', $data)->assertCreated();
        $this->assertDatabaseCount('anggota_kelas', 1);
        $this->assertNull($member->fresh()->approved_by);
    }

    public function test_only_owner_can_manage_whitelist_and_review_members(): void
    {
        $kelas = KelasMapel::factory()->create();
        $other = Guru::factory()->create();
        $member = $kelas->anggota()->create(['siswa_id' => Siswa::factory()->create()->id, 'join_method' => 'kode', 'requested_at' => now()]);
        $kelas->whitelist()->create(['guru_id' => $other->id, 'ditambahkan_oleh' => $kelas->guru_pembuat_id, 'status' => 'aktif']);
        $this->actingAs($other->user)->getJson('/api/v1/kelas-mapel/'.$kelas->id)->assertOk();
        $this->patchJson('/api/v1/kelas-mapel/'.$kelas->id.'/anggota/'.$member->id, ['status' => 'diterima'])->assertForbidden();
        $this->postJson('/api/v1/kelas-mapel/'.$kelas->id.'/whitelist', ['guru_id' => $other->id, 'status' => 'nonaktif'])->assertForbidden();
        $this->patchJson('/api/v1/kelas-mapel/'.$kelas->id, ['kode_kelas' => 'HACK-123'])->assertForbidden();
    }

    public function test_invited_teacher_can_manage_own_tasks_but_not_grade_or_modify_owner_tasks(): void
    {
        $kelas = KelasMapel::factory()->create();
        $piket = Guru::factory()->create();
        $student = Siswa::factory()->create();
        $base = '/api/v1/kelas-mapel/'.$kelas->id;
        $ownerTask = Tugas::factory()->create(['kelas_mapel_id' => $kelas->id]);
        $payload = ['judul' => 'Latihan dari guru piket', 'jenis' => 'tugas', 'deadline' => now()->addDay()->toDateTimeString()];
        $kelas->anggota()->create(['siswa_id' => $student->id, 'status' => 'diterima', 'join_method' => 'kode', 'requested_at' => now()]);

        $this->actingAs($piket->user)->getJson($base)->assertForbidden();
        $this->actingAs($kelas->pembuat->user)->postJson($base.'/whitelist', ['email' => $piket->user->email, 'status' => 'aktif'])
            ->assertOk()->assertJsonPath('data.guru_id', $piket->id);
        $this->assertDatabaseHas('notifikasi', ['user_id' => $piket->user_id, 'tipe' => 'undangan_guru']);
        $this->actingAs($piket->user)->getJson($base)->assertOk();
        $this->getJson($base.'/anggota')->assertOk();
        $this->getJson($base.'/tugas/'.$ownerTask->id.'/pengumpulan')->assertForbidden();
        $taskId = $this->postJson($base.'/tugas', [...$payload, 'guru_id' => $kelas->guru_pembuat_id])
            ->assertCreated()->assertJsonPath('data.guru_id', $piket->id)->json('data.id');
        $this->patchJson($base.'/tugas/'.$taskId, [...$payload, 'judul' => 'Latihan diperbarui'])->assertOk();
        $this->patchJson($base.'/tugas/'.$ownerTask->id, $payload)->assertForbidden();
        $this->deleteJson($base.'/tugas/'.$ownerTask->id)->assertForbidden();
        foreach (['ujian', 'jadwal', 'rekap'] as $resource) {
            $this->postJson($base.'/'.$resource, [])->assertForbidden();
        }
        $this->putJson($base.'/penilaian', [])->assertForbidden();
        $this->getJson($base.'/penilaian')->assertForbidden();
        $task = Tugas::query()->findOrFail($taskId);
        $task->pengumpulan()->create(['siswa_id' => $student->id, 'status' => 'dikumpulkan',
            'catatan_siswa' => 'Jawaban privat', 'submitted_at' => now()]);
        $this->getJson($base.'/tugas/'.$taskId.'/pengumpulan')->assertOk()
            ->assertJsonPath('data.data.0.status', 'dikumpulkan')
            ->assertJsonMissingPath('data.data.0.catatan_siswa')->assertJsonMissingPath('data.data.0.penilaian');
        $this->deleteJson($base)->assertForbidden();
        $ownedId = $this->postJson('/api/v1/kelas-mapel', ['nama_kelas_mapel' => 'Kelas yang saya ajar'])
            ->assertCreated()->assertJsonPath('data.guru_pembuat_id', $piket->id)->json('data.id');
        $this->assertTrue($piket->user->can('manageAcademic', KelasMapel::query()->findOrFail($ownedId)));
        $this->actingAs($kelas->pembuat->user)->postJson($base.'/whitelist', ['guru_id' => $piket->id, 'status' => 'nonaktif'])->assertOk();
        $this->actingAs($piket->user)->getJson($base)->assertForbidden();
        $this->deleteJson($base.'/tugas/'.$taskId)->assertForbidden();
        $this->assertDatabaseHas('tugas', ['id' => $taskId, 'judul' => 'Latihan diperbarui', 'deleted_at' => null]);
    }

    public function test_piket_task_deletion_preserves_submissions_and_existing_grades(): void
    {
        $kelas = KelasMapel::factory()->create();
        $piket = Guru::factory()->create();
        $student = Siswa::factory()->create();
        $task = Tugas::factory()->create(['kelas_mapel_id' => $kelas->id, 'guru_id' => $piket->id]);
        $kelas->whitelist()->create(['guru_id' => $piket->id, 'ditambahkan_oleh' => $kelas->guru_pembuat_id, 'status' => 'aktif']);
        $kelas->anggota()->create(['siswa_id' => $student->id, 'status' => 'diterima', 'join_method' => 'kode', 'requested_at' => now()]);
        $submission = $task->pengumpulan()->create(['siswa_id' => $student->id, 'status' => 'dikumpulkan', 'submitted_at' => now()]);
        $grade = $task->penilaian()->create(['siswa_id' => $student->id, 'nilai' => 80,
            'dinilai_oleh' => $kelas->guru_pembuat_id, 'dinilai_at' => now()]);
        $base = '/api/v1/kelas-mapel/'.$kelas->id;

        $this->actingAs($piket->user)->deleteJson($base.'/tugas/'.$task->id)->assertNoContent();

        $this->assertSoftDeleted($task);
        $this->assertModelExists($grade);
        $this->assertModelExists($submission);
        $this->actingAs($student->user)->getJson($base.'/tugas')->assertJsonCount(0, 'data.data');
        $this->getJson($base.'/penilaian')->assertJsonPath('data.data.0.id', $grade->id)
            ->assertJsonPath('data.data.0.siswa.diterima_di_kelas', true)->assertJsonPath('data.data.0.tugas.judul', $task->judul)
            ->assertJson(fn ($json) => $json->where('data.data.0.tugas.deleted_at', fn ($value) => filled($value))->etc());
    }

    public function test_teacher_can_add_and_remove_a_student_without_discarding_learning_history(): void
    {
        $kelas = KelasMapel::factory()->create();
        $student = Siswa::factory()->create();
        $task = Tugas::factory()->create(['kelas_mapel_id' => $kelas->id]);
        $base = '/api/v1/kelas-mapel/'.$kelas->id;

        $this->actingAs($student->user)->postJson($base.'/anggota', ['nis' => $student->nis])->assertForbidden();
        $memberId = $this->actingAs($kelas->pembuat->user)->postJson($base.'/anggota', ['nis' => $student->nis])
            ->assertCreated()->assertJsonPath('data.status', 'diterima')->assertJsonPath('data.join_method', 'manual')->json('data.id');
        $this->postJson($base.'/anggota', ['siswa_id' => $student->id])->assertUnprocessable()->assertJsonValidationErrors('siswa_id');
        $this->actingAs($student->user)->getJson($base)->assertOk();
        $submission = $task->pengumpulan()->create(['siswa_id' => $student->id, 'status' => 'dikumpulkan', 'submitted_at' => now()]);
        $grade = $task->penilaian()->create(['siswa_id' => $student->id, 'nilai' => 90,
            'dinilai_oleh' => $kelas->guru_pembuat_id, 'dinilai_at' => now()]);
        $this->actingAs($kelas->pembuat->user)->deleteJson($base.'/anggota/'.$memberId)->assertNoContent();
        $this->assertDatabaseHas('anggota_kelas', ['id' => $memberId, 'status' => 'ditolak']);
        $this->assertModelExists($submission);
        $this->getJson($base.'/penilaian')->assertJsonPath('data.data.0.id', $grade->id)
            ->assertJsonPath('data.data.0.siswa.diterima_di_kelas', false);
        $this->actingAs($student->user)->getJson($base)->assertForbidden();
    }

    public function test_owner_can_archive_class_with_delete_and_preserve_tasks(): void
    {
        $kelas = KelasMapel::factory()->create();
        $task = Tugas::factory()->create(['kelas_mapel_id' => $kelas->id]);

        $this->actingAs($kelas->pembuat->user)->deleteJson('/api/v1/kelas-mapel/'.$kelas->id)->assertNoContent();

        $this->assertDatabaseHas('kelas_mapel', ['id' => $kelas->id, 'status' => 'arsip']);
        $this->assertModelExists($task);
    }

    public function test_owner_cannot_remove_their_own_whitelist_entry(): void
    {
        $kelas = KelasMapel::factory()->create();
        $this->actingAs($kelas->pembuat->user)->postJson('/api/v1/kelas-mapel/'.$kelas->id.'/whitelist', [
            'guru_id' => $kelas->guru_pembuat_id, 'status' => 'nonaktif',
        ])->assertUnprocessable();
    }

    public function test_archived_class_denies_join_and_academic_writes(): void
    {
        $kelas = KelasMapel::factory()->create(['status' => 'arsip']);
        $this->actingAs($kelas->pembuat->user)->postJson('/api/v1/kelas-mapel/'.$kelas->id.'/tugas', [])->assertForbidden();
        $this->actingAs(Siswa::factory()->create()->user)->postJson('/api/v1/kelas-mapel/gabung', [
            'mapel_id' => $kelas->mapel_id, 'kode_kelas' => $kelas->kode_kelas,
        ])->assertUnprocessable();
    }

    public function test_guests_and_inactive_accounts_cannot_use_api(): void
    {
        $this->getJson('/api/v1/dashboard')->assertUnauthorized();
        $siswa = Siswa::factory()->create();
        $siswa->user->update(['status' => 'nonaktif']);
        $this->actingAs($siswa->user)->getJson('/api/v1/dashboard')->assertForbidden();
    }
}
