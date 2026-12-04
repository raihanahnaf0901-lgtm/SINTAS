<?php

namespace App\Http\Requests;

use App\Models\KelasMapel;
use App\Services\SchoolContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreKelasMapelRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user?->status !== 'aktif' || $user->role !== 'guru' || $user->guru === null) {
            return false;
        }

        return $user->can('create', KelasMapel::class);
    }

    public function rules(): array
    {
        return [
            'sekolah_id' => ['nullable', 'integer', 'exists:sekolah,id'],
            'mapel_id' => ['nullable', 'integer', 'exists:mapel,id'],
            'nama_kelas_mapel' => ['required', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string', 'max:10000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                if ($this->filled('sekolah_id')) {
                    abort_unless($this->user()->guru->keanggotaanSekolah()
                        ->where('sekolah_id', $this->integer('sekolah_id'))->exists(), 403);
                }
                $school = app(SchoolContext::class)->school($this);
                if ($this->filled('sekolah_id') && $school === null) {
                    $validator->errors()->add('sekolah', 'Sekolah yang dipilih harus aktif dan keanggotaan Anda harus sudah diterima.');
                }
            },
        ];
    }
}
