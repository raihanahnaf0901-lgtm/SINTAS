<?php

use App\Models\AdminAplikasi;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('sintas:buat-admin', function (): int {
    if (AdminAplikasi::query()->exists()) {
        $this->warn('Akun admin-sintas sudah tersedia. Ubah password dari panel admin.');

        return 1;
    }

    $password = $this->secret('Password admin-sintas');
    $confirmation = $this->secret('Ulangi password');
    $validation = Validator::make(['password' => $password, 'password_confirmation' => $confirmation], [
        'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(12)->mixedCase()->numbers()],
    ]);
    if ($validation->fails() || strlen((string) $password) > 72) {
        $this->error('Gunakan 12–72 byte dengan huruf besar, huruf kecil, dan angka. Ulangi password yang sama.');

        return 1;
    }

    DB::transaction(function () use ($password): void {
        $admin = AdminAplikasi::create(['id' => 1, 'username' => AdminAplikasi::USERNAME, 'password' => $password]);
        DB::table('admin_audit_logs')->insert([
            'admin_id' => $admin->id, 'action' => 'admin_created', 'target' => $admin->username, 'created_at' => now(),
        ]);
    });
    $this->info('Akun admin-sintas siap digunakan.');

    return 0;
})->purpose('Buat akun tunggal admin aplikasi SINTAS');
