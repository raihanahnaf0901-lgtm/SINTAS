<?php

namespace App\Http\Controllers;

use App\Models\PembayaranSekolah;
use App\Services\SchoolSubscriptionPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class PembayaranSekolahController extends Controller
{
    public function synchronize(PembayaranSekolah $pembayaran, SchoolSubscriptionPayment $payments): JsonResponse
    {
        Gate::authorize('pay', $pembayaran->sekolah);

        return response()->json(['data' => $payments->synchronize($pembayaran)]);
    }
}
