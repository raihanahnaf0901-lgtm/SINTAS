<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('sekolah')->where('status', 'pending')->select(['id', 'admin_guru_id'])
            ->chunkById(100, function ($schools): void {
                foreach ($schools as $school) {
                    DB::transaction(function () use ($school): void {
                        $teacher = DB::table('guru')->where('id', $school->admin_guru_id)->lockForUpdate()->first();
                        $user = User::query()->where('role', 'guru')->find($teacher?->user_id);
                        if ($user === null) {
                            return;
                        }

                        $founder = DB::table('keanggotaan_sekolah')->where('sekolah_id', $school->id)
                            ->where('guru_id', $teacher->id)->where('status', 'pending');
                        if (! $founder->exists()) {
                            return;
                        }

                        $updated = DB::table('sekolah')->where('id', $school->id)->where('status', 'pending')
                            ->update(['status' => 'aktif', 'updated_at' => now()]);
                        if ($updated === 0) {
                            return;
                        }

                        $founder->update(['status' => 'diterima', 'reviewed_at' => now(), 'reviewed_by' => $teacher->id, 'updated_at' => now()]);
                        $user->assignRole(Role::findOrCreate('admin_sekolah', 'web'));
                    });
                }
            });
    }

    public function down(): void
    {
        // Do not remove access from teachers who rely on schools activated by this migration.
    }
};
