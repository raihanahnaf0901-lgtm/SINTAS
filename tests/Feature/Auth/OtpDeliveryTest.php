<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\KodeVerifikasiAkun;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Mockery;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\AbstractStream;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Tests\TestCase;

class OtpDeliveryTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['gmail.com'])]
    #[TestWith(['smk.belajar.id'])]
    public function test_registration_sends_a_link_free_otp_to_the_registered_email(string $domain): void
    {
        config(['mail.default' => 'array', 'mail.from.address' => 'sintas@example.com', 'app.url' => 'http://localhost:8000']);
        $email = 'siswa.otp@'.$domain;
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        $this->postJson(route('siswa-registration-code.store'), [
            'name' => 'Siswa OTP', 'email' => $email,
            'password' => 'private-password', 'password_confirmation' => 'private-password',
        ])->assertAccepted();

        $user = User::where('email', $email)->sole();
        $this->assertSame('pending', $user->status);
        $this->assertGuest();
        $message = $transport->messages()->sole()->getOriginalMessage();
        $this->assertSame([$email], array_map(fn ($address) => $address->getAddress(), $message->getTo()));
        $this->assertSame('Kode Verifikasi Pendaftaran SINTAS', $message->getSubject());
        $text = $message->getTextBody();
        $html = $message->getHtmlBody();
        $this->assertIsString($text);
        $this->assertIsString($html);
        $this->assertSame(1, preg_match('/\b([0-9]{6})\b/', $text, $matches));
        $this->assertTrue(Hash::check($matches[1], $user->otpVerifications()->sole()->code_hash));
        $this->assertStringContainsString($matches[1], $html);
        $this->assertDoesNotMatchRegularExpression('/(?:href|src)\s*=/i', $html);
        $this->assertStringNotContainsString('localhost', $text.$html);
        $this->assertStringNotContainsString('laravel.com', $text.$html);
        $this->assertNotEmpty($message->getHeaders()->get('X-Sintas-Otp-Reference')?->getBodyAsString());
    }

    public function test_otp_html_escapes_the_recipient_name(): void
    {
        config(['mail.default' => 'array', 'mail.from.address' => 'sintas@example.com']);
        $user = User::factory()->make(['email' => 'escape@gmail.com', 'name' => '<script>alert("name")</script>']);
        $transport = Mail::mailer('array')->getSymfonyTransport();

        $user->notify(new KodeVerifikasiAkun('314159', 'register', 10));

        $html = $transport->messages()->sole()->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    #[TestWith(['siswa'])]
    #[TestWith(['guru'])]
    public function test_registration_flags_the_confirmed_school_email_typo_before_sending(string $role): void
    {
        Notification::fake();

        $this->postJson(route($role.'-registration-code.store'), [
            'name' => 'Pengguna OTP', 'email' => 'pengguna@SMK.BELAR.ID', 'nip' => '123456789012345678',
            'password' => 'private-password', 'password_confirmation' => 'private-password',
        ])->assertUnprocessable()->assertJsonPath('errors.email.0', 'Periksa domain email. Untuk akun belajar SMK, gunakan @smk.belajar.id.');

        $this->assertDatabaseMissing('users', ['email' => 'pengguna@smk.belar.id']);
        Notification::assertNothingSent();
    }

    public function test_smtp_failover_does_not_report_a_code_written_only_to_logs_as_sent(): void
    {
        config(['mail.default' => 'failover', 'mail.mailers.smtp.transport' => 'smtp-unavailable',
            'mail.mailers.log.channel' => 'null', 'mail.from.address' => 'sintas@example.com']);
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->once()->andThrow(new TransportException('Connection timed out.'));
        $transport->shouldReceive('__toString')->andReturn('smtp-test');
        Mail::extend('smtp-unavailable', fn () => $transport);

        $this->postJson(route('siswa-registration-code.store'), [
            'name' => 'Siswa OTP', 'email' => 'no-delivery@example.com',
            'password' => 'private-password', 'password_confirmation' => 'private-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'no-delivery@example.com']);
        $this->assertDatabaseCount('otp_verifications', 0);
    }

    public function test_registration_and_password_reset_can_issue_fresh_codes_after_a_week(): void
    {
        $this->freezeTime();
        Notification::fake();
        $registration = [
            'name' => 'Siswa OTP', 'email' => 'inactive-week@gmail.com',
            'password' => 'private-password', 'password_confirmation' => 'private-password',
        ];
        $this->postJson(route('siswa-registration-code.store'), $registration)->assertAccepted();
        $user = User::where('email', $registration['email'])->sole();
        $this->postJson(route('password.otp.request'), ['email' => $user->email])->assertAccepted();
        $oldCodes = $user->otpVerifications()->pluck('id');

        $this->travel(7)->days();
        $this->postJson(route('siswa-registration-code.store'), $registration)->assertAccepted();
        $this->postJson(route('password.otp.request'), ['email' => $user->email])->assertAccepted();

        $this->assertSame(2, $user->otpVerifications()->whereKey($oldCodes)->whereNotNull('used_at')->count());
        $this->assertSame(2, $user->otpVerifications()->whereNull('used_at')->where('expires_at', '>', now())->count());
        Notification::assertSentToTimes($user, KodeVerifikasiAkun::class, 4);
        $this->assertGuest();
    }

    #[TestWith(['gmail.com', 'aktif'])]
    #[TestWith(['smk.belajar.id', 'aktif'])]
    #[TestWith(['gmail.com', 'pending'])]
    #[TestWith(['smk.belajar.id', 'pending'])]
    public function test_reset_request_sends_a_link_free_otp_to_active_or_pending_accounts(string $domain, string $status): void
    {
        config(['mail.default' => 'array', 'mail.from.address' => 'sintas@example.com', 'app.url' => 'http://localhost:8000']);
        $user = User::factory()->unverified()->create(['email' => 'reset.otp@'.$domain, 'status' => $status]);
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        $this->postJson(route('password.otp.request'), ['email' => $user->email])->assertAccepted();

        $message = $transport->messages()->sole()->getOriginalMessage();
        $this->assertSame([$user->email], array_map(fn ($address) => $address->getAddress(), $message->getTo()));
        $this->assertSame('Kode Verifikasi Reset Password SINTAS', $message->getSubject());
        $text = $message->getTextBody();
        $html = $message->getHtmlBody();
        $this->assertSame(1, preg_match('/\b([0-9]{6})\b/', $text, $matches));
        $record = $user->otpVerifications()->sole();
        $this->assertSame('reset_password', $record->purpose);
        $this->assertTrue(Hash::check($matches[1], $record->code_hash));
        $this->assertStringContainsString($matches[1], $html);
        $this->assertDoesNotMatchRegularExpression('/(?:href|src)\s*=/i', $html);
        $this->assertStringNotContainsString('localhost', $html.$text);
        $this->assertSame($status, $user->fresh()->status);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertGuest();
    }

    public function test_accepted_otp_logs_a_message_id_without_the_code_or_plaintext_email(): void
    {
        config(['mail.default' => 'array', 'mail.from.address' => 'sintas@example.com']);
        $user = User::factory()->make(['email' => 'trace@smk.belajar.id']);
        $notification = new KodeVerifikasiAkun('314159', 'register', 10);
        $transport = Mail::mailer('array')->getSymfonyTransport();
        Log::spy();

        $user->notify($notification);

        $messageId = $transport->messages()->sole()->getMessageId();
        Log::shouldHaveReceived('info')->once()->with('OTP accepted by mail transport', Mockery::on(
            fn (array $context): bool => ($context['reference'] ?? null) === $notification->reference
                && ($context['message_id'] ?? null) === $messageId
                && ($context['recipient_domain'] ?? null) === 'smk.belajar.id'
                && ! empty($context['recipient_hash'])
                && ! str_contains(json_encode($context), '314159')
                && ! str_contains(json_encode($context), $user->email)
        ));
    }

    public function test_unrelated_email_does_not_create_an_otp_delivery_log(): void
    {
        config(['mail.default' => 'array', 'mail.from.address' => 'sintas@example.com']);
        Log::spy();

        Mail::raw('Pesan biasa.', fn ($message) => $message->to('ordinary@gmail.com')->subject('Pesan biasa'));

        Log::shouldNotHaveReceived('info');
    }

    #[TestWith(['535 authentication failed SECRET_TEST_VALUE', 'authentication_failed', 'Server email menolak akun pengirim. Pengelola SINTAS perlu memeriksa App Password email.'])]
    #[TestWith(['Connection timed out SECRET_TEST_VALUE', 'connection_failed', 'Server SINTAS belum dapat terhubung ke layanan email. Coba lagi beberapa saat.'])]
    #[TestWith(['Daily user sending limit exceeded SECRET_TEST_VALUE', 'sending_limit', 'Batas pengiriman layanan email tercapai. Coba lagi nanti atau hubungi pengelola SINTAS.'])]
    #[TestWith(['Connection failed: certificate verify failed SECRET_TEST_VALUE', 'certificate_failed', 'SINTAS tidak bisa memverifikasi sertifikat layanan email. Hubungi pengelola SINTAS.'])]
    #[TestWith(['Unexpected mail failure SECRET_TEST_VALUE', 'delivery_failed', 'Email belum berhasil dikirim. Coba lagi atau hubungi pengelola SINTAS.'])]
    public function test_mail_failure_returns_422_with_actionable_error_and_rolls_back_registration(string $error, string $reason, string $message): void
    {
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException($error));
        Log::spy();

        $this->postJson(route('siswa-registration-code.store'), [
            'name' => 'Siswa OTP', 'email' => 'failure@gmail.com',
            'password' => 'private-password', 'password_confirmation' => 'private-password',
        ])->assertUnprocessable()->assertJsonPath('errors.email.0', $message.' Kode sebelumnya tetap berlaku selama belum kedaluwarsa.');

        $this->assertDatabaseMissing('users', ['email' => 'failure@gmail.com']);
        $this->assertDatabaseCount('otp_verifications', 0);
        $this->assertDatabaseHas('otp_delivery_events', ['status' => 'failed', 'purpose' => 'register', 'recipient_domain' => 'gmail.com', 'reason' => $reason]);
        Log::shouldHaveReceived('warning')->once()->with('OTP mail delivery failed', Mockery::on(
            fn (array $context): bool => ($context['reason'] ?? null) === $reason
                && ! empty($context['reference'])
                && ($context['recipient_domain'] ?? null) === 'gmail.com'
                && ! str_contains(json_encode($context), 'SECRET_TEST_VALUE')
                && ! str_contains(json_encode($context), 'failure@gmail.com')
        ));
        Log::shouldNotHaveReceived('info');
    }

    public function test_smtp_connection_is_retried_before_sending_one_registration_code(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'sintas@example.com']);
        $transport = Mockery::mock(SmtpTransport::class);
        $stream = Mockery::mock(AbstractStream::class);
        $transport->shouldReceive('start')->once()->ordered()->andThrow(new TransportException('Connection timed out.'));
        $transport->shouldReceive('getStream')->once()->andReturn($stream);
        $stream->shouldReceive('terminate')->once();
        $transport->shouldReceive('start')->once()->ordered();
        $transport->shouldReceive('send')->once()->ordered()->andReturnUsing(fn ($message, $envelope) => new SentMessage($message, $envelope));
        Mail::mailer('smtp')->setSymfonyTransport($transport);

        $this->postJson(route('siswa-registration-code.store'), [
            'name' => 'Siswa OTP', 'email' => 'retry@example.com',
            'password' => 'private-password', 'password_confirmation' => 'private-password',
        ])->assertAccepted();

        $this->assertDatabaseHas('users', ['email' => 'retry@example.com', 'status' => 'pending']);
        $this->assertDatabaseCount('otp_verifications', 1);
    }

    #[TestWith(['Connection timed out.', 2, 'connection_failed'])]
    #[TestWith(['535 Authentication failed.', 1, 'authentication_failed'])]
    public function test_unavailable_smtp_never_submits_email_or_leaves_a_registration(string $error, int $attempts, string $reason): void
    {
        config(['mail.default' => 'smtp']);
        $transport = Mockery::mock(SmtpTransport::class);
        $stream = Mockery::mock(AbstractStream::class);
        $transport->shouldReceive('start')->times($attempts)->andThrow(new TransportException($error));
        $transport->shouldReceive('getStream')->times($attempts)->andReturn($stream);
        $stream->shouldReceive('terminate')->times($attempts);
        $transport->shouldNotReceive('send');
        Mail::mailer('smtp')->setSymfonyTransport($transport);
        Log::spy();

        $this->postJson(route('siswa-registration-code.store'), [
            'name' => 'Siswa OTP', 'email' => 'unavailable@example.com',
            'password' => 'private-password', 'password_confirmation' => 'private-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'unavailable@example.com']);
        $this->assertDatabaseCount('otp_verifications', 0);
        Log::shouldHaveReceived('warning')->once()->with('OTP mail delivery failed', Mockery::on(
            fn (array $context): bool => $context['stage'] === 'connect' && $context['reason'] === $reason
        ));
    }

    #[TestWith(['log'])]
    #[TestWith(['array'])]
    public function test_non_delivering_mailer_returns_422_outside_testing(string $mailer): void
    {
        config(['mail.default' => $mailer]);
        Notification::fake();
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->app->detectEnvironment(fn () => 'local');

        try {
            $this->postJson(route('siswa-registration-code.store'), [
                'name' => 'Siswa OTP', 'email' => 'disabled@gmail.com',
                'password' => 'private-password', 'password_confirmation' => 'private-password',
            ])->assertUnprocessable()->assertJsonPath('errors.email.0', 'Layanan email belum dikonfigurasi untuk mengirim kode. Hubungi pengelola SINTAS.');

            $this->assertDatabaseMissing('users', ['email' => 'disabled@gmail.com']);
            $this->assertDatabaseCount('otp_verifications', 0);
            Notification::assertNothingSent();
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }
}
