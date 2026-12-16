<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\KelasMapel;
use App\Models\NilaiTambahan;
use App\Models\Siswa;
use App\Models\Tugas;
use App\Services\XlsxNilai;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use ZipArchive;

class NilaiTambahanTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_adds_and_edits_a_named_grade_without_overwriting_a_duplicate(): void
    {
        $kelas = KelasMapel::factory()->create();
        $student = $this->member($kelas);
        $outsider = Siswa::factory()->create();
        $base = $this->base($kelas).'/nilai-tambahan';
        $this->actingAs($kelas->pembuat->user);
        $data = ['siswa_id' => $student->id, 'judul' => 'Presentasi kelompok', 'jenis' => 'tugas', 'nilai' => 80, 'bobot' => 2, 'catatan' => 'Rubrik kelas'];

        $id = $this->postJson($base, $data)->assertCreated()
            ->assertJsonPath('data.sumber', 'manual')->assertJsonPath('data.siswa.id', $student->id)->json('data.id');
        $this->postJson($base, [...$data, 'judul' => 'presentasi   KELOMPOK', 'nilai' => 55])
            ->assertUnprocessable()->assertJsonValidationErrors('judul');
        $this->postJson($base, [...$data, 'siswa_id' => $outsider->id])->assertUnprocessable()->assertJsonValidationErrors('siswa_id');
        $this->assertDatabaseHas('nilai_tambahan', ['id' => $id, 'nilai' => 80]);

        $this->patchJson($base.'/'.$id, [...$data, 'nilai' => 95.25])
            ->assertOk()->assertJsonPath('data.nilai', '95.25');
        $this->assertDatabaseCount('nilai_tambahan', 1);
        $this->assertDatabaseHas('nilai_tambahan', ['id' => $id, 'nilai' => 95.25, 'bobot' => 2, 'dinilai_oleh' => $kelas->guru_pembuat_id]);
    }

    public function test_recap_and_export_combine_sintas_manual_and_excel_scores_with_weights(): void
    {
        $kelas = KelasMapel::factory()->create();
        $student = $this->member($kelas, '00000715');
        $task = Tugas::factory()->create(['kelas_mapel_id' => $kelas->id, 'judul' => 'Latihan SINTAS']);
        $base = $this->base($kelas);
        $this->actingAs($kelas->pembuat->user);
        $this->putJson($base.'/penilaian', ['siswa_id' => $student->id, 'tugas_id' => $task->id, 'nilai' => 80])->assertOk();
        $task->delete();
        $this->postJson($base.'/nilai-tambahan', [
            'siswa_id' => $student->id, 'judul' => '=Evaluasi lisan', 'jenis' => 'tugas', 'nilai' => 90, 'bobot' => 2,
        ])->assertCreated();

        $token = $this->preview($kelas, [[$student->nis, null, 'Praktik', 'UH', 75, null, 'Nilai lab']])
            ->assertOk()->assertJsonPath('data.rows.0.nis', '00000715')->json('data.token');
        $this->postJson($base.'/rekap/excel/confirm', ['token' => $token, 'mode' => 'skip'])
            ->assertOk()->assertJsonPath('data.inserted', 1);
        $config = $this->postJson($base.'/rekap', [
            'nama_konfigurasi' => 'Semester 1', 'status' => 'aktif',
            'komponen' => [['jenis' => 'tugas', 'bobot' => 60, 'metode' => 'rata_rata'], ['jenis' => 'UH', 'bobot' => 40, 'metode' => 'rata_rata']],
        ])->assertCreated()->json('data.id');

        $this->getJson($base.'/rekap/'.$config)->assertOk()
            ->assertJsonPath('data.data.0.nilai_akhir', 82)
            ->assertJsonPath('data.data.0.rincian_nilai.0.diarsipkan', true)
            ->assertJsonPath('data.data.0.rincian_nilai.1.sumber', 'manual')
            ->assertJsonPath('data.data.0.rincian_nilai.2.sumber', 'excel');

        $download = $this->get($base.'/rekap/'.$config.'/excel')->assertOk()
            ->assertHeader('Content-Type', XlsxNilai::MIME);
        $path = $download->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        try {
            $this->assertTrue($zip->open($path, ZipArchive::RDONLY));
            $details = $zip->getFromName('xl/worksheets/sheet2.xml');
            $this->assertIsString($details);
            $this->assertStringContainsString('00000715', $details);
            $this->assertStringContainsString('Latihan SINTAS', $details);
            $this->assertStringContainsString('Diarsipkan', $details);
            $this->assertStringContainsString('Impor Excel', $details);
            $this->assertStringContainsString('>82</v>', $zip->getFromName('xl/worksheets/sheet1.xml'));
            $this->assertStringContainsString('=Evaluasi lisan', $details);
            $this->assertStringNotContainsString('<f>', $details);
        } finally {
            if ($zip->filename !== '') {
                $zip->close();
            }
            unlink($path);
        }
    }

    public function test_preview_validates_members_duplicates_and_scores_before_any_writes(): void
    {
        $kelas = KelasMapel::factory()->create();
        $student = $this->member($kelas);
        $outsider = Siswa::factory()->create();
        $this->actingAs($kelas->pembuat->user);

        $result = $this->preview($kelas, [
            [null, $student->id, 'Proyek', 'tugas', 90],
            [$student->nis, null, 'PROYEK', 'tugas', 75],
            [null, $outsider->id, 'Luar kelas', 'tugas', 80],
            [null, $student->id, 'Nilai salah', 'UH', 102],
        ])->assertOk()->assertJsonCount(1, 'data.rows')->assertJsonCount(3, 'data.errors')
            ->assertJsonPath('data.token', null);

        $this->assertSame([3, 4, 5], array_column($result->json('data.errors'), 'row'));
        $this->assertStringContainsString('duplikat', $result->json('data.errors.0.message'));
        $this->assertStringContainsString('anggota kelas', $result->json('data.errors.1.message'));
        $this->assertStringContainsString('antara 0 dan 100', $result->json('data.errors.2.message'));
        $this->assertDatabaseCount('nilai_tambahan', 0);
    }

    public function test_confirm_skip_and_update_are_explicit_and_preview_cannot_be_reused(): void
    {
        $kelas = KelasMapel::factory()->create();
        $student = $this->member($kelas);
        $grade = NilaiTambahan::factory()->create(['kelas_mapel_id' => $kelas->id, 'siswa_id' => $student->id, 'judul' => 'Praktik', 'nilai' => 70]);
        $this->actingAs($kelas->pembuat->user);
        $base = $this->base($kelas);
        $rows = [[$student->nis, (string) $student->id, 'praktik', 'tugas', 88.5]];

        $token = $this->preview($kelas, $rows)->assertOk()->assertJsonPath('data.rows.0.existing.nilai', '70.00')->json('data.token');
        $this->assertSame('70.00', $grade->fresh()->nilai);
        $this->postJson($base.'/rekap/excel/confirm', ['token' => $token, 'mode' => 'skip'])
            ->assertOk()->assertJsonPath('data.skipped', 1);
        $this->assertSame('70.00', $grade->fresh()->nilai);
        $this->postJson($base.'/rekap/excel/confirm', ['token' => $token, 'mode' => 'update'])
            ->assertUnprocessable()->assertJsonValidationErrors('token');

        $token = $this->preview($kelas, $rows)->assertOk()->json('data.token');
        $this->postJson($base.'/rekap/excel/confirm', ['token' => $token, 'mode' => 'update'])
            ->assertOk()->assertJsonPath('data.updated', 1);
        $this->assertDatabaseHas('nilai_tambahan', ['id' => $grade->id, 'nilai' => 88.5, 'sumber' => 'excel']);

        $this->patchJson($base.'/nilai-tambahan/'.$grade->id, ['siswa_id' => $student->id, 'judul' => 'Praktik', 'jenis' => 'tugas', 'nilai' => 89])
            ->assertOk()->assertJsonPath('data.sumber', 'excel');
        $this->assertDatabaseCount('nilai_tambahan', 1);
    }

    public function test_confirm_rejects_a_preview_after_values_or_class_membership_change(): void
    {
        $kelas = KelasMapel::factory()->create();
        $student = $this->member($kelas);
        $this->actingAs($kelas->pembuat->user);
        $base = $this->base($kelas);
        $preview = $this->preview($kelas, [[null, $student->id, 'Proyek', 'tugas', 90]])
            ->assertOk()->json('data.token');

        $this->postJson($base.'/nilai-tambahan', ['siswa_id' => $student->id, 'judul' => 'Proyek', 'jenis' => 'tugas', 'nilai' => 81])->assertCreated();
        $this->postJson($base.'/rekap/excel/confirm', ['token' => $preview, 'mode' => 'update'])
            ->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertDatabaseHas('nilai_tambahan', ['siswa_id' => $student->id, 'nilai' => 81]);

        $preview = $this->preview($kelas, [[null, $student->id, 'Proyek', 'tugas', 90]])
            ->assertOk()->json('data.token');
        $kelas->anggota()->where('siswa_id', $student->id)->update(['status' => 'ditolak']);
        $this->postJson($base.'/rekap/excel/confirm', ['token' => $preview, 'mode' => 'update'])
            ->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertDatabaseHas('nilai_tambahan', ['siswa_id' => $student->id, 'nilai' => 81]);
    }

    public function test_student_only_sees_their_grades_and_piket_cannot_manage_or_download_them(): void
    {
        $kelas = KelasMapel::factory()->create();
        $student = $this->member($kelas);
        $other = $this->member($kelas);
        $piket = Guru::factory()->create();
        $kelas->whitelist()->create(['guru_id' => $piket->id, 'ditambahkan_oleh' => $kelas->guru_pembuat_id, 'status' => 'aktif']);
        $ownGrade = NilaiTambahan::factory()->create(['kelas_mapel_id' => $kelas->id, 'siswa_id' => $student->id]);
        NilaiTambahan::factory()->create(['kelas_mapel_id' => $kelas->id, 'siswa_id' => $other->id]);
        $base = $this->base($kelas);

        $this->actingAs($student->user)->getJson($base.'/nilai-tambahan')->assertOk()
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $ownGrade->id);
        $this->postJson($base.'/nilai-tambahan')->assertForbidden();
        $this->getJson($base.'/rekap/excel/template')->assertForbidden();
        $this->actingAs($piket->user)->getJson($base.'/nilai-tambahan')->assertForbidden();
        $this->postJson($base.'/nilai-tambahan')->assertForbidden();
        $this->postJson($base.'/rekap/excel/preview')->assertForbidden();
        $this->postJson($base.'/rekap/excel/confirm')->assertForbidden();
        $this->getJson($base.'/rekap/excel/template')->assertForbidden();
        $this->assertDatabaseCount('nilai_tambahan', 2);
    }

    public function test_template_preserves_leading_zero_identifiers_and_rejects_empty_upload(): void
    {
        $kelas = KelasMapel::factory()->create();
        $student = $this->member($kelas, '00000713');
        $base = $this->base($kelas);
        $this->actingAs($kelas->pembuat->user);
        $result = $this->get($base.'/rekap/excel/template')->assertOk()->assertHeader('Content-Type', XlsxNilai::MIME);
        $path = $result->baseResponse->getFile()->getPathname();
        try {
            $this->assertSame(['00000713', (string) $student->id, null, null, null, null, null], app(XlsxNilai::class)->read($path)[2]);
            $this->postJson($base.'/rekap/excel/preview', ['file' => new UploadedFile($path, 'nilai.xlsx', XlsxNilai::MIME, null, true)])
                ->assertUnprocessable()->assertJsonPath('errors.file.0', 'Belum ada nilai yang diisi di workbook.');
        } finally {
            unlink($path);
        }
    }

    #[TestWith(['formula', 'berisi rumus'])]
    #[TestWith(['doctype', 'Struktur XML'])]
    public function test_import_rejects_a_workbook_with_formula_or_doctype(string $alteration, string $message): void
    {
        $kelas = KelasMapel::factory()->create();
        $student = $this->member($kelas);
        $this->actingAs($kelas->pembuat->user);
        $path = app(XlsxNilai::class)->write(['Nilai' => [XlsxNilai::HEADERS, [null, $student->id, 'Proyek', 'tugas', 90]]]);
        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $modified = $alteration === 'formula'
                ? str_replace('<v>90</v>', '<f>80+10</f><v>90</v>', $sheet)
                : str_replace('<worksheet ', '<!DOCTYPE worksheet><worksheet ', $sheet);
            $zip->addFromString('xl/worksheets/sheet1.xml', $modified);
            $zip->close();

            $result = $this->postJson($this->base($kelas).'/rekap/excel/preview', ['file' => new UploadedFile($path, 'nilai.xlsx', XlsxNilai::MIME, null, true)])
                ->assertUnprocessable()->assertJsonValidationErrors('file');
            $this->assertStringContainsString($message, $result->json('errors.file.0'));
        } finally {
            unlink($path);
        }
        $this->assertDatabaseCount('nilai_tambahan', 0);
    }

    private function preview(KelasMapel $kelas, array $rows): TestResponse
    {
        $path = app(XlsxNilai::class)->write(['Nilai' => [XlsxNilai::HEADERS, ...$rows]]);
        try {
            return $this->postJson($this->base($kelas).'/rekap/excel/preview', ['file' => new UploadedFile($path, 'nilai.xlsx', XlsxNilai::MIME, null, true)]);
        } finally {
            unlink($path);
        }
    }

    private function member(KelasMapel $kelas, ?string $nis = null): Siswa
    {
        $student = Siswa::factory()->create($nis === null ? [] : ['nis' => $nis]);
        $kelas->anggota()->create(['siswa_id' => $student->id, 'status' => 'diterima', 'join_method' => 'kode', 'requested_at' => now()]);

        return $student;
    }

    private function base(KelasMapel $kelas): string
    {
        return '/api/v1/kelas-mapel/'.$kelas->id;
    }
}
