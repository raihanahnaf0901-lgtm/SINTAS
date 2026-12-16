<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class AdminAplikasi extends Authenticatable
{
    use HasApiTokens;

    public const USERNAME = 'admin-sintas';

    protected $table = 'admin_aplikasi';

    protected $fillable = ['id', 'username', 'password'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }
}
