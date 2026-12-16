<?php

namespace App\Listeners;

use App\Services\OtpDeliveryHistory;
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
            $domain = substr(strrchr($address, '@') ?: '@', 1);
            $purpose = $event->message->getHeaders()->get('X-Sintas-Otp-Purpose')?->getBodyAsString() ?? 'unknown';
            Log::info('OTP accepted by mail transport', [
                'reference' => $reference,
                'purpose' => $purpose,
                'message_id' => $event->sent->getMessageId(),
                'recipient_domain' => $domain,
                'recipient_hash' => hash_hmac('sha256', $address, (string) config('app.key')),
                'mailer' => config('mail.default'),
            ]);
            if (! in_array(config('mail.default'), ['log', 'array'], true)) {
                app(OtpDeliveryHistory::class)->record($reference, $purpose, $domain, 'accepted');
            }
        }
    }
}
