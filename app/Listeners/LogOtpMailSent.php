<?php

namespace App\Listeners;

use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Log;

class LogOtpMailSent
{
    /**
     * Handle the event.
     */
    public function handle(MessageSent $event): void
    {
        $reference = $event->message->getHeaders()->get('X-Sintas-Otp-Reference')?->getBodyAsString();
        if ($reference === null) {
            return;
        }

        foreach ($event->message->getTo() as $recipient) {
            $address = strtolower($recipient->getAddress());
            Log::info('OTP accepted by mail transport', [
                'reference' => $reference,
                'purpose' => $event->message->getHeaders()->get('X-Sintas-Otp-Purpose')?->getBodyAsString(),
                'message_id' => $event->sent->getMessageId(),
                'recipient_domain' => substr(strrchr($address, '@'), 1),
                'recipient_hash' => hash_hmac('sha256', $address, (string) config('app.key')),
                'mailer' => config('mail.default'),
            ]);
        }
    }
}
