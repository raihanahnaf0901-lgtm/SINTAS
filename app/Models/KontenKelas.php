<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class KontenKelas extends Model
{
    use SoftDeletes;

    protected $table = 'konten_kelas';

    protected $fillable = ['kelas_mapel_id', 'guru_id', 'jenis', 'judul', 'isi', 'tautan'];

    public function guru(): BelongsTo
    {
        return $this->belongsTo(Guru::class);
    }
}
