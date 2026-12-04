<?php

namespace App\Models;

use Database\Factories\NilaiTambahanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class NilaiTambahan extends Model
{
    /** @use HasFactory<NilaiTambahanFactory> */
    use HasFactory;

    protected $table = 'nilai_tambahan';

    protected $fillable = ['kelas_mapel_id', 'siswa_id', 'dinilai_oleh', 'judul', 'jenis', 'sumber', 'nilai', 'bobot', 'catatan'];

    protected $hidden = ['judul_key', 'dinilai_oleh'];

    protected function casts(): array
    {
        return ['nilai' => 'decimal:2', 'bobot' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::saving(function (NilaiTambahan $grade): void {
            $grade->judul = Str::squish($grade->judul);
            $grade->judul_key = self::titleKey($grade->judul);
        });
    }

    public static function titleKey(string $title): string
    {
        return hash('sha256', Str::lower(Str::squish($title)));
    }

    public static function scoreRules(): array
    {
        return [
            'judul' => ['required', 'string', 'max:255'],
            'jenis' => ['required', Rule::in(['tugas', 'UH', 'US'])],
            'nilai' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'bobot' => ['nullable', 'numeric', 'between:0.01,100', 'decimal:0,2'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class);
    }
}
