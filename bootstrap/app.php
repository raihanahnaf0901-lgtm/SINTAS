<?php

use App\Exceptions\OtpDeliveryException;
use App\Http\Middleware\HandleInertiaRequests;
use App\Services\OtpDeliveryHistory;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (OtpDeliveryException $exception): void {
            app(OtpDeliveryHistory::class)->record($exception->reference, $exception->purpose, $exception->domain, 'failed', $exception->reason);
        });

        $exceptions->render(function (ValidationException $exception, Request $request): void {
            if (! $request->isMethod('post') || ! $request->is('api/v1/kelas-mapel/*/tugas/*/pengumpulan')) {
                return;
            }

            $file = $request->file('file');
            Log::notice('Pengumpulan tugas ditolak oleh validasi.', [
                'path' => $request->path(),
                'fields' => array_keys($exception->errors()),
                'rules' => $exception->validator->failed(),
                'upload_error' => $file instanceof UploadedFile ? $file->getError() : null,
                'file_size' => $file instanceof UploadedFile && $file->isValid() ? $file->getSize() : null,
            ]);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
