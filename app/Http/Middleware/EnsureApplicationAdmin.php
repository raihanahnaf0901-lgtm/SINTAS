<?php

namespace App\Http\Middleware;

use App\Models\AdminAplikasi;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureApplicationAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user();
        abort_unless($admin instanceof AdminAplikasi
            && $admin->getKey() === 1
            && $admin->currentAccessToken() instanceof PersonalAccessToken
            && $admin->tokenCan('admin_aplikasi'), 403);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
