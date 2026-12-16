<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class OtpDeliveryHistory
{
    public function record(string $reference, string $purpose, string $domain, string $status, ?string $reason = null): void
    {
        rescue(fn () => DB::table('otp_delivery_events')->insertOrIgnore([
            'reference' => $reference,
            'purpose' => $purpose,
            'recipient_domain' => $domain,
            'status' => $status,
            'reason' => $reason,
            'created_at' => now(),
        ]));
    }
}
