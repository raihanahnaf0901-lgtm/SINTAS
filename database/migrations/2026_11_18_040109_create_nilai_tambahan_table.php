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
        Schema::create('nilai_tambahan', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('kelas_mapel_id')->constrained('kelas_mapel')->restrictOnDelete();
            $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
            $table->foreignId('dinilai_oleh')->constrained('guru')->restrictOnDelete();
            $table->string('judul');
            $table->string('judul_key', 64);
            $table->enum('jenis', ['tugas', 'UH', 'US']);
            $table->enum('sumber', ['manual', 'excel']);
            $table->decimal('nilai', 5, 2);
            $table->decimal('bobot', 5, 2)->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();
            $table->unique(['kelas_mapel_id', 'siswa_id', 'jenis', 'judul_key'], 'nilai_tambahan_siswa_jenis_judul_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('nilai_tambahan');
    }
};
