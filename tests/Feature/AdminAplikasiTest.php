<?php

namespace Tests\Feature;

use App\Models\AdminAplikasi;
use App\Models\Guru;
use App\Models\KelasMapel;
use App\Models\Sekolah;
use App\Models\User;
use App\Services\OtpDeliveryHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAplikasiTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/admin-aplikasi/';

    private const PASSWORD = 'PengujianAdmin456';

    private function adminToken(): string
    {
        $admin = AdminAplikasi::create(['id' => 1, 'username' => 'admin-sintas', 'password' => self::PASSWORD]);

        return $admin->createToken('test', ['admin_aplikasi'], now()->addHour())->plainTextToken;
    }

    public function test_only_application_admin_can_read_admin_data(): void
    {
        $this->getJson(self::BASE.'overview')->assertUnauthorized();
        $schoolAdmin = Sekolah::factory()->withAdmin()->create()->admin->user;
        $this->actingAs($schoolAdmin, 'web')->getJson(self::BASE.'overview')->assertForbidden();
        $this->actingAs(User::factory()->create(), 'web')->getJson(self::BASE.'overview')->assertForbidden();
    }

    public function test_bootstrap_creates_one_admin_with_a_hashed_password(): void
    {
        $this->artisan('sintas:buat-admin')->expectsQuestion('Password admin-sintas', self::PASSWORD)
            ->expectsQuestion('Ulangi password', self::PASSWORD)->assertSuccessful();
        $admin = AdminAplikasi::query()->sole();
        $this->assertSame('admin-sintas', $admin->username);
        $this->assertTrue(Hash::check(self::PASSWORD, $admin->password));
        $this->assertArrayNotHasKey('password', $admin->toArray());
        $this->artisan('sintas:buat-admin')->assertFailed();
        $this->assertDatabaseCount('admin_aplikasi', 1);
    }

    public function test_login_issues_a_revocable_token_and_records_the_action(): void
    {
        $this->adminToken();
        $this->postJson(self::BASE.'login', ['username' => 'admin-sintas', 'password' => 'wrong-password'])->assertUnauthorized();
        $session = $this->postJson(self::BASE.'login', ['username' => 'admin-sintas', 'password' => self::PASSWORD])->assertOk();
        $this->withToken($session->json('token'))->getJson(self::BASE.'session')->assertOk()->assertJsonPath('username', 'admin-sintas');
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'login', 'target' => 'admin-sintas']);
        Auth::forgetGuards();
        $this->postJson(self::BASE.'logout')->assertOk();
        Auth::forgetGuards();
        $this->getJson(self::BASE.'session')->assertUnauthorized();
    }

    public function test_password_rotation_ends_all_admin_sessions(): void
    {
        $token = $this->adminToken();
        $this->withToken($token)->patchJson(self::BASE.'password', [
            'current_password' => 'Incorrect123', 'password' => 'PengujianBaru123', 'password_confirmation' => 'PengujianBaru123',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        Auth::forgetGuards();
        $this->patchJson(self::BASE.'password', [
            'current_password' => self::PASSWORD, 'password' => 'PengujianBaru123', 'password_confirmation' => 'PengujianBaru123',
        ])->assertOk();
        Auth::forgetGuards();
        $this->getJson(self::BASE.'session')->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'password_changed']);
        $this->postJson(self::BASE.'login', ['username' => 'admin-sintas', 'password' => 'PengujianBaru123'])->assertOk();
    }

    public function test_school_and_account_changes_require_a_reason_and_are_audited(): void
    {
        $school = Sekolah::factory()->create(['nama_sekolah' => 'SMK Uji']);
        $other = Sekolah::factory()->create();
        $account = User::factory()->create();
        $pending = User::factory()->unverified()->create(['status' => 'pending']);
        $this->withToken($this->adminToken());

        $this->getJson(self::BASE.'schools?q=SMK%20Uji')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonMissingPath('data.0.kode_sekolah');
        $this->patchJson(self::BASE.'schools/'.$school->id, [
            'nama_sekolah' => 'SMK Uji Baru', 'npsn' => $other->npsn, 'reason' => 'Koreksi nama resmi',
        ])->assertUnprocessable()->assertJsonValidationErrors('npsn');
        $this->patchJson(self::BASE.'schools/'.$school->id, [
            'nama_sekolah' => 'SMK Uji Baru', 'npsn' => $school->npsn, 'reason' => 'Koreksi nama resmi',
        ])->assertOk();
        $this->getJson(self::BASE.'users?q='.urlencode($account->email))->assertOk()->assertJsonPath('total', 1)
            ->assertJsonMissingPath('data.0.password');
        $this->patchJson(self::BASE.'users/'.$account->id, ['status' => 'nonaktif'])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->patchJson(self::BASE.'users/'.$account->id, ['status' => 'nonaktif', 'reason' => 'Laporan akun bermasalah'])->assertOk();
        $this->assertSame('nonaktif', $account->refresh()->status);
        $this->patchJson(self::BASE.'users/'.$pending->id, ['status' => 'aktif', 'reason' => 'Permintaan pengguna'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson(self::BASE.'audit?q=Akun')->assertOk()->assertJsonPath('data.0.action', 'user_suspended');
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'school_updated', 'target' => 'Sekolah #'.$school->id]);
    }

    public function test_otp_history_filters_failures_to_the_same_window_as_overview(): void
    {
        $this->freezeTime();
        $history = app(OtpDeliveryHistory::class);
        $this->travelTo(now()->subDays(8), function () use ($history): void {
            $history->record('old-failure', 'register', 'dummy.test', 'failed', 'connection_failed');
        });
        $history->record('recent-failure', 'register', 'dummy.test', 'failed', 'connection_failed');
        $history->record('recent-success', 'register', 'dummy.test', 'accepted');

        $this->withToken($this->adminToken())->getJson(self::BASE.'overview')->assertOk()
            ->assertJsonPath('otp_failures', 1);
        $this->getJson(self::BASE.'otp?status=failed&days=7')->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.reference', 'recent-failure');
        $this->getJson(self::BASE.'otp?status=failed')->assertOk()->assertJsonPath('total', 2);
        $this->getJson(self::BASE.'otp?days=7')->assertOk()->assertJsonPath('total', 2);
        $this->getJson(self::BASE.'otp')->assertOk()->assertJsonPath('total', 3);
        $this->getJson(self::BASE.'otp?days=0')->assertUnprocessable()->assertJsonValidationErrors('days');
    }

    public function test_summary_uses_data_and_otp_history_does_not_reveal_secrets(): void
    {
        $school = Sekolah::factory()->create();
        $teacher = Guru::factory()->create();
        KelasMapel::factory()->create(['sekolah_id' => $school->id, 'guru_pembuat_id' => $teacher->id]);
        KelasMapel::factory()->create(['guru_pembuat_id' => $teacher->id]);
        $history = app(OtpDeliveryHistory::class);
        $history->record('reference-test', 'register', 'example.test', 'failed', 'connection_failed');
        $history->record('reference-test', 'register', 'example.test', 'failed', 'connection_failed');

        $this->withToken($this->adminToken())->getJson(self::BASE.'overview')->assertOk()
            ->assertJsonPath('classes', 2)->assertJsonPath('otp_failures', 1);
        $this->getJson(self::BASE.'activity?days=7&school='.$school->id)->assertOk()->assertJsonPath('classes', 1);
        $this->getJson(self::BASE.'otp?status=failed&q=example.test')->assertOk()->assertJsonPath('data.0.recipient_domain', 'example.test')
            ->assertJsonMissingPath('data.0.email')->assertJsonMissingPath('data.0.code_hash');
    }
}
