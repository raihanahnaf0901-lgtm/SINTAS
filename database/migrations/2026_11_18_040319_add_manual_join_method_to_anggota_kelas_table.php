<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('anggota_kelas', function (Blueprint $table) {
            $table->enum('join_method', ['kode', 'link', 'manual'])->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('anggota_kelas')->where('join_method', 'manual')->update(['join_method' => 'kode']);
        Schema::table('anggota_kelas', function (Blueprint $table) {
            $table->enum('join_method', ['kode', 'link'])->change();
        });
    }
};
