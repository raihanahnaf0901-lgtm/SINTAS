<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;

class KodeVerifikasiAkun extends Notification
{
    public readonly string $reference;

    public function __construct(public readonly string $code, public readonly string $purpose, public readonly int $minutes)
    {
        $this->reference = (string) Str::uuid();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $label = match ($this->purpose) {
            'register' => 'Pendaftaran',
            'reset_password' => 'Reset Password',
            default => 'Login',
        };

        return (new MailMessage)->subject('Kode Verifikasi '.$label.' SINTAS')
            ->view(['html' => 'emails.otp', 'text' => 'emails.otp-text'], [
                'recipientName' => $notifiable->name, 'code' => $this->code,
                'minutes' => $this->minutes, 'purposeLabel' => $label,
            ])
            ->withSymfonyMessage(function (Email $message): void {
                $message->getHeaders()->addTextHeader('X-Sintas-Otp-Reference', $this->reference);
                $message->getHeaders()->addTextHeader('X-Sintas-Otp-Purpose', $this->purpose);
            });
    }
}
