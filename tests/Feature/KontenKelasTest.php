<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\KelasMapel;
use App\Models\Siswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KontenKelasTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_manages_material_and_only_members_can_read_it(): void
    {
        $kelas = KelasMapel::factory()->create();
        $siswa = Siswa::factory()->create();
        $kelas->anggota()->create(['siswa_id' => $siswa->id, 'status' => 'diterima', 'join_method' => 'kode', 'requested_at' => now()]);
        $path = '/api/v1/kelas-mapel/'.$kelas->id.'/materi';

        $this->getJson($path)->assertUnauthorized();
        $this->actingAs(Siswa::factory()->create()->user)->getJson($path)->assertForbidden();
        $id = $this->actingAs($kelas->pembuat->user)->postJson($path, [
            'judul' => 'Rangkaian listrik', 'isi' => 'Baca halaman 12.', 'tautan' => 'https://example.test/materi', 'guru_id' => 999,
        ])->assertCreated()->assertJsonPath('data.guru_id', $kelas->guru_pembuat_id)->json('data.id');

        $this->actingAs($siswa->user)->getJson($path)->assertOk()->assertJsonPath('data.data.0.judul', 'Rangkaian listrik')
            ->assertJsonPath('data.data.0.can_update', false);
        $this->patchJson($path.'/'.$id, ['judul' => 'Perubahan siswa', 'isi' => 'Teks'])->assertForbidden();
        $this->actingAs($kelas->pembuat->user)->patchJson($path.'/'.$id, ['judul' => 'Rangkaian seri', 'isi' => 'Catatan baru'])
            ->assertOk()->assertJsonPath('data.judul', 'Rangkaian seri');
        $this->deleteJson($path.'/'.$id)->assertOk();
        $this->assertSoftDeleted('konten_kelas', ['id' => $id]);
        $this->getJson($path)->assertJsonCount(0, 'data.data');
    }

    public function test_piket_can_publish_and_manage_only_their_own_announcements_until_revoked(): void
    {
        $kelas = KelasMapel::factory()->create();
        $piket = Guru::factory()->create();
        $siswa = Siswa::factory()->create();
        $akses = $kelas->whitelist()->create(['guru_id' => $piket->id, 'ditambahkan_oleh' => $kelas->guru_pembuat_id, 'status' => 'aktif']);
        $kelas->anggota()->create(['siswa_id' => $siswa->id, 'status' => 'diterima', 'join_method' => 'kode', 'requested_at' => now()]);
        $base = '/api/v1/kelas-mapel/'.$kelas->id;
        $data = ['judul' => 'Kegiatan hari ini', 'isi' => 'Bawa buku catatan.'];

        $ownerId = $this->actingAs($kelas->pembuat->user)->postJson($base.'/pengumuman', $data)->assertCreated()->json('data.id');
        $this->actingAs($piket->user)->postJson($base.'/materi', $data)->assertForbidden();
        $this->patchJson($base.'/pengumuman/'.$ownerId, $data)->assertForbidden();
        $piketId = $this->postJson($base.'/pengumuman', $data)->assertCreated()->assertJsonPath('data.guru_id', $piket->id)->json('data.id');
        $this->assertDatabaseHas('notifikasi', ['user_id' => $siswa->user_id, 'tipe' => 'pengumuman', 'pesan' => $data['judul']]);
        $this->patchJson($base.'/pengumuman/'.$piketId, [...$data, 'judul' => 'Kegiatan besok'])->assertOk();
        $akses->update(['status' => 'nonaktif']);
        $this->getJson($base.'/pengumuman')->assertForbidden();
        $this->deleteJson($base.'/pengumuman/'.$piketId)->assertForbidden();
        $this->assertDatabaseHas('konten_kelas', ['id' => $piketId, 'judul' => 'Kegiatan besok', 'deleted_at' => null]);
    }

    public function test_rejects_unsafe_links_and_items_outside_the_class_or_content_type(): void
    {
        $kelas = KelasMapel::factory()->create();
        $other = KelasMapel::factory()->create(['guru_pembuat_id' => $kelas->guru_pembuat_id]);
        $base = '/api/v1/kelas-mapel/'.$kelas->id;
        $data = ['judul' => 'Materi', 'isi' => 'Petunjuk belajar'];

        $this->actingAs($kelas->pembuat->user)->postJson($base.'/materi', [...$data, 'tautan' => 'javascript:alert(1)'])
            ->assertUnprocessable()->assertJsonValidationErrors('tautan');
        $id = $this->postJson($base.'/materi', $data)->assertCreated()->json('data.id');
        $this->patchJson('/api/v1/kelas-mapel/'.$other->id.'/materi/'.$id, $data)->assertNotFound();
        $this->deleteJson($base.'/pengumuman/'.$id)->assertNotFound();
        $this->assertDatabaseHas('konten_kelas', ['id' => $id, 'kelas_mapel_id' => $kelas->id, 'jenis' => 'materi', 'deleted_at' => null]);
    }
}
