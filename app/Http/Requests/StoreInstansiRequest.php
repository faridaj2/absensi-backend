<?php

namespace App\Http\Requests;

use App\Models\Instansi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInstansiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isSuperadmin();
    }

    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:255'],
            'jenis' => ['required', 'string', 'max:255'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'mode_absensi_siswa' => ['required', Rule::in([Instansi::MODE_PER_JAM, Instansi::MODE_PER_HARI])],
            'jenis_kelas_siswa' => ['required', Rule::in([Instansi::KELAS_FORMAL, Instansi::KELAS_DINIYAH])],
            'kode_admin' => [
                Rule::requiredIf(fn () => $this->input('jenis_kelas_siswa') === Instansi::KELAS_FORMAL),
                'nullable',
                'string',
                'max:50',
            ],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_meter' => ['required', 'integer', 'min:1', 'max:10000'],
        ];
    }
}
