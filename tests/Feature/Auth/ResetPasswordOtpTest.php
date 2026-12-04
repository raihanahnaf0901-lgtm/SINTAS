<?php

namespace Tests\Feature\Auth;

use App\Models\Guru;
use App\Models\Siswa;
use App\Models\User;
use App\Notifications\KodeVerifikasiAkun;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ResetPasswordOtpTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_reset_otp_is_single_use_and_invalidates_outstanding_login_codes(): void
    {
        Notification::fake();
        $user = Siswa::factory()->create()->user;
        $user->otpVerifications()->create(['purpose' => 'login', 'code_hash' => Hash::make('123456'), 'expires_at' => now()->addMinutes(10)]);
        $this->postJson(route('password.otp.request'), ['email' => $user->email])->assertAccepted();
        $code = Notification::sent($user, KodeVerifikasiAkun::class)->sole()->code;
        $data = ['email' => $user->email, 'code' => $code, 'password' => 'new-private-password', 'password_confirmation' => 'new-private-password'];
        $this->postJson(route('password.otp.reset'), $data)->assertOk();
        $this->assertTrue(Hash::check('new-private-password', $user->fresh()->password));
        $this->assertSame(0, $user->otpVerifications()->whereNull('used_at')->count());
        $this->postJson(route('password.otp.reset'), $data)->assertUnprocessable();
    }

    public function test_unknown_email_returns_the_same_reset_request_response(): void
    {
        Notification::fake();
        $this->postJson(route('password.otp.request'), ['email' => 'unknown@gmail.com'])->assertAccepted();
        Notification::assertNothingSent();
    }

    #[TestWith(['siswa'])]
    #[TestWith(['guru'])]
    public function test_active_accounts_can_reset_password_using_their_email_otp(string $role): void
    {
        Notification::fake();
        $user = ($role === 'guru' ? Guru::factory() : Siswa::factory())->create()->user;

        $this->postJson(route('password.otp.request'), ['email' => ' '.strtoupper($user->email).' '])->assertAccepted();

        $notification = Notification::sent($user, KodeVerifikasiAkun::class)->sole();
        $this->assertSame('reset_password', $notification->purpose);
        $this->postJson(route('password.otp.reset'), $this->resetData($user, $notification->code))->assertOk();
        $this->assertTrue(Hash::check('new-private-password', $user->fresh()->password));
        $this->assertSame('aktif', $user->fresh()->status);
        $this->assertGuest();
    }

    #[TestWith(['siswa'])]
    #[TestWith(['guru'])]
    public function test_pending_account_only_activates_after_valid_reset_otp_and_can_login_with_new_password(string $role): void
    {
        $this->freezeTime();
        Notification::fake();
        $user = ($role === 'guru' ? Guru::factory() : Siswa::factory())
            ->for(User::factory()->unverified()->state(['role' => $role, 'status' => 'pending']), 'user')->create()->user;
        $originalPassword = $user->password;
        $registrationOtp = $user->otpVerifications()->create([
            'purpose' => 'register', 'code_hash' => Hash::make('123456'), 'expires_at' => now()->addMinutes(10),
        ]);

        $this->postJson(route('password.otp.request'), ['email' => $user->email])->assertAccepted();

        $notification = Notification::sent($user, KodeVerifikasiAkun::class)->sole();
        $this->assertSame('reset_password', $notification->purpose);
        $this->assertSame('pending', $user->fresh()->status);
        $this->assertNull($user->fresh()->email_verified_at);
        $wrongCode = $notification->code === '000000' ? '111111' : '000000';
        $this->postJson(route('password.otp.reset'), $this->resetData($user, $wrongCode))
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertSame('pending', $user->fresh()->status);
        $this->assertSame($originalPassword, $user->fresh()->password);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertGuest();

        $this->postJson(route('password.otp.reset'), $this->resetData($user, $notification->code))->assertOk();

        $this->assertSame('aktif', $user->fresh()->status);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertTrue(Hash::check('new-private-password', $user->fresh()->password));
        $this->assertNotNull($registrationOtp->fresh()->used_at);
        $this->assertSame(0, $user->otpVerifications()->whereNull('used_at')->count());
        $this->assertGuest();
        $this->post(route('login'), ['role' => $role, 'email' => $user->email, 'password' => 'new-private-password'])
            ->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($user);
    }

    #[TestWith(['pending'])]
    #[TestWith(['aktif'])]
    public function test_expired_reset_otp_does_not_change_password_or_status(string $status): void
    {
        $this->freezeTime();
        Notification::fake();
        $user = Siswa::factory()->for(User::factory()->unverified()->state(['status' => $status]), 'user')->create()->user;
        $originalPassword = $user->password;
        $this->postJson(route('password.otp.request'), ['email' => $user->email])->assertAccepted();
        $code = Notification::sent($user, KodeVerifikasiAkun::class)->sole()->code;
        $this->travel(11)->minutes();

        $this->postJson(route('password.otp.reset'), $this->resetData($user, $code))
            ->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->assertSame($status, $user->fresh()->status);
        $this->assertSame($originalPassword, $user->fresh()->password);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertGuest();
    }

    #[TestWith(['register'])]
    #[TestWith(['login'])]
    public function test_other_otp_purposes_cannot_reset_a_password(string $purpose): void
    {
        $user = Siswa::factory()->create()->user;
        $originalPassword = $user->password;
        $user->otpVerifications()->create([
            'purpose' => $purpose, 'code_hash' => Hash::make('123456'), 'expires_at' => now()->addMinutes(10),
        ]);

        $this->postJson(route('password.otp.reset'), $this->resetData($user, '123456'))
            ->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->assertSame($originalPassword, $user->fresh()->password);
        $this->assertGuest();
    }

    public function test_inactive_account_receives_generic_response_but_no_reset_email(): void
    {
        Notification::fake();
        $user = Siswa::factory()->create()->user;
        $user->update(['status' => 'nonaktif']);

        $response = $this->postJson(route('password.otp.request'), ['email' => $user->email])->assertAccepted();
        $unknown = $this->postJson(route('password.otp.request'), ['email' => 'unknown@gmail.com'])->assertAccepted();

        $this->assertSame($unknown->json(), $response->json());
        $this->assertSame('nonaktif', $user->fresh()->status);
        $this->assertDatabaseCount('otp_verifications', 0);
        Notification::assertNothingSent();
    }

    public function test_failed_reset_resend_preserves_previous_code(): void
    {
        $user = Siswa::factory()->create()->user;
        $previous = $user->otpVerifications()->create([
            'purpose' => 'reset_password', 'code_hash' => Hash::make('123456'), 'expires_at' => now()->addMinutes(10),
        ]);
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('SMTP unavailable'));

        $this->postJson(route('password.otp.request'), ['email' => $user->email])
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertNull($previous->fresh()->used_at);
        $this->assertDatabaseCount('otp_verifications', 1);
        Notification::fake();
        $this->postJson(route('password.otp.reset'), $this->resetData($user, '123456'))->assertOk();
        $this->assertTrue(Hash::check('new-private-password', $user->fresh()->password));
        Notification::assertNothingSent();
    }

    public function test_successful_reset_revokes_existing_database_sessions(): void
    {
        config(['session.driver' => 'database']);
        Notification::fake();
        $user = Siswa::factory()->create()->user;
        DB::table('sessions')->insert(['id' => 'old-user-session', 'user_id' => $user->id,
            'payload' => base64_encode(serialize([])), 'last_activity' => now()->timestamp]);
        $this->postJson(route('password.otp.request'), ['email' => $user->email])->assertAccepted();
        $code = Notification::sent($user, KodeVerifikasiAkun::class)->sole()->code;

        $this->postJson(route('password.otp.reset'), $this->resetData($user, $code))->assertOk();

        $this->assertDatabaseMissing('sessions', ['id' => 'old-user-session']);
        $this->assertGuest();
    }

    public function test_recent_registration_otp_does_not_block_password_recovery_for_a_pending_account(): void
    {
        $this->freezeTime();
        Notification::fake();
        $user = Siswa::factory()->for(User::factory()->unverified()->state(['status' => 'pending']), 'user')->create()->user;
        app(OtpService::class)->send($user, 'register');
        $registrationOtp = $user->otpVerifications()->where('purpose', 'register')->sole();

        $this->postJson(route('password.otp.request'), ['email' => $user->email])->assertAccepted();

        $this->assertNull($registrationOtp->fresh()->used_at);
        $this->assertSame('pending', $user->fresh()->status);
        $resetNotification = Notification::sent($user, KodeVerifikasiAkun::class)
            ->first(fn ($notification) => $notification->purpose === 'reset_password');
        $this->assertNotNull($resetNotification);
        Notification::assertSentToTimes($user, KodeVerifikasiAkun::class, 2);
        $this->postJson(route('password.otp.reset'), $this->resetData($user, $resetNotification->code))->assertOk();
        $this->assertNotNull($registrationOtp->fresh()->used_at);
        $this->assertSame('aktif', $user->fresh()->status);
    }

    public function test_registration_rate_limit_does_not_block_password_recovery(): void
    {
        $this->freezeTime();
        Notification::fake();
        $user = Siswa::factory()->create()->user;
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/register', [])->assertUnprocessable();
        }
        $this->postJson('/register', [])->assertTooManyRequests();

        $this->postJson(route('password.otp.request'), ['email' => $user->email])->assertAccepted();

        Notification::assertSentTo($user, KodeVerifikasiAkun::class,
            fn ($notification) => $notification->purpose === 'reset_password');
        $this->assertSame('reset_password', $user->otpVerifications()->sole()->purpose);
    }

    private function resetData(User $user, string $code): array
    {
        return ['email' => $user->email, 'code' => $code, 'password' => 'new-private-password',
            'password_confirmation' => 'new-private-password'];
    }
}
