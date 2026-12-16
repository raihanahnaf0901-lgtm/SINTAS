<?php

namespace App\Services;

use App\Exceptions\OtpDeliveryException;
use App\Models\User;
use App\Notifications\KodeVerifikasiAkun;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Throwable;

class OtpService
{
    public function send(User $user, string $purpose): void
    {
        if (! app()->runningUnitTests() && in_array(config('mail.default'), ['log', 'array'], true)) {
            throw ValidationException::withMessages(['email' => 'Layanan email belum dikonfigurasi untuk mengirim kode. Hubungi pengelola SINTAS.']);
        }

        $key = 'otp-resend:'.$purpose.':'.$user->id;
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $minutes = max(1, (int) config('otp.expires_minutes'));
        DB::transaction(function () use ($user, $purpose, $code, $minutes, $key): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            if (! $this->canUsePurpose($locked, $purpose)
                || $locked->email !== $user->email || $locked->password !== $user->password) {
                throw ValidationException::withMessages(['email' => 'Akun berubah atau tidak aktif. Ulangi permintaan.']);
            }
            if (RateLimiter::tooManyAttempts($key, 1)) {
                $seconds = RateLimiter::availableIn($key);
                throw ValidationException::withMessages(['email' => "Tunggu {$seconds} detik sebelum mengirim ulang kode."]);
            }
            $locked->otpVerifications()->where('purpose', $purpose)->whereNull('used_at')->update(['used_at' => now()]);

            $record = $locked->otpVerifications()->create([
                'code_hash' => Hash::make($code), 'purpose' => $purpose,
                'expires_at' => now()->addMinutes($minutes), 'attempts' => 0,
            ]);
            $notification = new KodeVerifikasiAkun($code, $purpose, $minutes);
            $stage = 'connect';
            try {
                $this->connectSmtp();
                $stage = 'send';
                $locked->notify($notification);
            } catch (Throwable $exception) {
                $reason = $this->mailFailureReason($exception);
                $domain = substr(strrchr($locked->email, '@') ?: '@', 1);
                Log::warning('OTP mail delivery failed', [
                    'reference' => $notification->reference, 'purpose' => $purpose, 'user_id' => $locked->id,
                    'recipient_domain' => $domain,
                    'mailer' => config('mail.default'), 'reason' => $reason, 'stage' => $stage,
                    'exception_type' => $exception::class,
                ]);
                $message = match ($reason) {
                    'authentication_failed' => 'Server email menolak akun pengirim. Pengelola SINTAS perlu memeriksa App Password email.',
                    'sending_limit' => 'Batas pengiriman layanan email tercapai. Coba lagi nanti atau hubungi pengelola SINTAS.',
                    'certificate_failed' => 'SINTAS tidak bisa memverifikasi sertifikat layanan email. Hubungi pengelola SINTAS.',
                    'connection_failed' => 'Server SINTAS belum dapat terhubung ke layanan email. Coba lagi beberapa saat.',
                    default => 'Email belum berhasil dikirim. Coba lagi atau hubungi pengelola SINTAS.',
                };
                throw OtpDeliveryException::failed(
                    $message.' Kode sebelumnya tetap berlaku selama belum kedaluwarsa.',
                    $notification->reference,
                    $purpose,
                    $domain,
                    $reason,
                );
            }
            $record->update(['expires_at' => now()->addMinutes($minutes)]);
            RateLimiter::hit($key, max(1, (int) config('otp.resend_after_seconds', 15)));
        });
    }

    private function connectSmtp(): void
    {
        if (config('mail.default') !== 'smtp') {
            return;
        }

        $transport = Mail::mailer('smtp')->getSymfonyTransport();
        if (! $transport instanceof SmtpTransport) {
            return;
        }

        // Retry only before the SMTP transaction can submit the email.
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $transport->start();

                return;
            } catch (TransportExceptionInterface $exception) {
                $transport->getStream()->terminate();
                if ($attempt === 2 || $this->mailFailureReason($exception) !== 'connection_failed') {
                    throw $exception;
                }
            }
        }
    }

    private function mailFailureReason(Throwable $exception): string
    {
        $error = strtolower($exception->getMessage());

        return match (true) {
            str_contains($error, '535'), str_contains($error, 'authenticate') => 'authentication_failed',
            str_contains($error, 'quota'), str_contains($error, 'sending limit'), str_contains($error, 'daily user sending') => 'sending_limit',
            str_contains($error, 'certificate verify failed'), str_contains($error, 'peer certificate') => 'certificate_failed',
            str_contains($error, 'timed out'), str_contains($error, 'connection'), str_contains($error, 'getaddrinfo'), str_contains($error, 'unable to connect with starttls') => 'connection_failed',
            default => 'delivery_failed',
        };
    }

    private function canUsePurpose(User $user, string $purpose): bool
    {
        return in_array($user->role, ['siswa', 'guru'], true) && match ($purpose) {
            'register' => $user->status === 'pending',
            'login' => $user->status === 'aktif',
            'reset_password' => in_array($user->status, ['pending', 'aktif'], true),
            default => false,
        };
    }

    public function consume(User $user, string $purpose, string $code, Closure $success): bool
    {
        return DB::transaction(function () use ($user, $purpose, $code, $success): bool {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($locked->email !== $user->email || ! $this->canUsePurpose($locked, $purpose)) {
                return false;
            }
            $record = $locked->otpVerifications()->where('purpose', $purpose)->whereNull('used_at')
                ->latest('id')->lockForUpdate()->first();
            if (! $record) {
                return false;
            }
            $limit = max(1, (int) config('otp.max_attempts'));
            if ($record->expires_at->lessThanOrEqualTo(now()) || $record->attempts >= $limit) {
                $record->update(['used_at' => now()]);

                return false;
            }
            if (! Hash::check($code, $record->code_hash)) {
                $record->update(['attempts' => $record->attempts + 1,
                    'used_at' => $record->attempts + 1 >= $limit ? now() : null]);

                return false;
            }
            $record->update(['used_at' => now()]);
            $success($locked);

            return true;
        });
    }
}
