<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('konten_kelas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kelas_mapel_id')->constrained('kelas_mapel')->restrictOnDelete();
            $table->foreignId('guru_id')->constrained('guru')->restrictOnDelete();
            $table->string('jenis', 20);
            $table->string('judul');
            $table->mediumText('isi');
            $table->string('tautan', 2048)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['kelas_mapel_id', 'jenis', 'deleted_at', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('konten_kelas');
    }
};
