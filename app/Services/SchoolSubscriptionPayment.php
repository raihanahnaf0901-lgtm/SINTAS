<?php

namespace App\Services;

use App\Models\Guru;
use App\Models\KeanggotaanSekolah;
use App\Models\KelasMapel;
use App\Models\PembayaranSekolah;
use App\Models\Sekolah;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class SchoolSubscriptionPayment
{
    public function __construct(private MidtransPayment $gateway) {}

    public function synchronize(PembayaranSekolah $payment): PembayaranSekolah
    {
        $status = $this->gateway->status($payment->order_id);
        if ($status === null) {
            return $payment->refresh();
        }

        $this->applyVerifiedStatus($payment, $status);

        return $payment->refresh();
    }

    /** @param array<string, mixed> $payload */
    public function handleNotification(array $payload): void
    {
        abort_unless($this->gateway->verifySignature($payload), 403, 'Notifikasi pembayaran tidak sah.');
        $payment = PembayaranSekolah::query()->where('order_id', $payload['order_id'])->first();
        if ($payment !== null) {
            $this->synchronize($payment);
        }
    }

    /** @param array<string, mixed> $status */
    private function applyVerifiedStatus(PembayaranSekolah $payment, array $status): void
    {
        $amount = $status['gross_amount'] ?? null;
        $amountMatches = is_string($amount) && preg_match('/^\d+(?:\.0{1,2})?$/D', $amount)
            && ltrim(explode('.', $amount)[0], '0') === (string) $payment->amount;
        abort_unless(($status['order_id'] ?? null) === $payment->order_id
            && ($status['currency'] ?? null) === 'IDR' && $amountMatches, 422, 'Data pembayaran tidak cocok dengan tagihan sekolah.');

        $gatewayStatus = $status['transaction_status'] ?? null;
        abort_unless(is_string($gatewayStatus), 503, 'Status dari layanan pembayaran tidak valid.');

        DB::transaction(function () use ($payment, $status, $gatewayStatus): void {
            $ownerId = Sekolah::query()->findOrFail($payment->sekolah_id)->admin_guru_id;
            $owner = Guru::query()->with('user')->lockForUpdate()->findOrFail($ownerId);
            $school = Sekolah::query()->lockForUpdate()->findOrFail($payment->sekolah_id);
            $lockedPayment = PembayaranSekolah::query()->lockForUpdate()->findOrFail($payment->id);

            if ($lockedPayment->activated_at !== null || $lockedPayment->status === 'paid') {
                return;
            }

            $paid = (string) ($status['status_code'] ?? '') === '200'
                && in_array($gatewayStatus, ['settlement', 'capture'], true)
                && (! isset($status['fraud_status']) || $status['fraud_status'] === 'accept')
                && ($gatewayStatus !== 'capture' || ($status['fraud_status'] ?? null) === 'accept');

            $lockedPayment->gateway_status = $gatewayStatus;
            $lockedPayment->transaction_id = is_string($status['transaction_id'] ?? null) ? $status['transaction_id'] : null;

            if (! $paid) {
                $lockedPayment->status = match ($gatewayStatus) {
                    'deny', 'failure' => 'failed',
                    'cancel' => 'cancelled',
                    'expire' => 'expired',
                    default => $lockedPayment->status,
                };
                $lockedPayment->save();

                return;
            }

            $lockedPayment->status = 'paid';
            $lockedPayment->paid_at = now();
            $lockedPayment->save();

            if ($school->status === 'nonaktif') {
                return;
            }

            if ($school->status === 'pending' && $owner->user !== null) {
                $membership = KeanggotaanSekolah::query()->where('guru_id', $owner->id)
                    ->where('sekolah_id', $school->id)->lockForUpdate()->firstOrFail();
                $membership->update(['status' => 'diterima', 'reviewed_at' => now(), 'reviewed_by' => $owner->id]);
                KelasMapel::query()->where('guru_pembuat_id', $owner->id)->whereNull('sekolah_id')
                    ->update(['sekolah_id' => $school->id]);
                $owner->user->assignRole(Role::findOrCreate('admin_sekolah', 'web'));
                $school->status = 'aktif';
            }

            $start = $school->subscription_ends_at?->isFuture() ? $school->subscription_ends_at->copy() : now();
            $end = $lockedPayment->duration_months !== null
                ? $start->addMonthsNoOverflow($lockedPayment->duration_months)
                : $start->addDays($lockedPayment->duration_days);
            $school->update(['subscription_ends_at' => $end]);
            $lockedPayment->update(['activated_at' => now()]);
        });
    }
}
