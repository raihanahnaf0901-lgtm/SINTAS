<?php

namespace Database\Factories;

use App\Models\Guru;
use App\Models\KelasMapel;
use App\Models\NilaiTambahan;
use App\Models\Siswa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NilaiTambahan>
 */
class NilaiTambahanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kelas_mapel_id' => KelasMapel::factory(),
            'siswa_id' => Siswa::factory(),
            'dinilai_oleh' => Guru::factory(),
            'judul' => fake()->sentence(3),
            'jenis' => 'tugas',
            'sumber' => 'manual',
            'nilai' => 85,
            'bobot' => null,
            'catatan' => null,
        ];
    }
}
