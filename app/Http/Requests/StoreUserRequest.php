<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isSuperadmin() || $this->user()->isAdmin();
    }

    public function rules(): array
    {
        return [
            'name' => [Rule::requiredIf(! $this->user()->isAdmin() || ! User::where('email', (string) $this->input('email'))->exists()), 'nullable', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::when(! $this->user()->isAdmin(), [Rule::unique('users', 'email')]),
            ],
            'password' => [Rule::requiredIf(! $this->user()->isAdmin() || ! User::where('email', (string) $this->input('email'))->exists()), 'nullable', 'string', 'min:8'],
            'role' => ['required', Rule::in(User::ROLES)],
            'instansi_id' => ['nullable', 'exists:instansis,id'],
            'instansi_ids' => ['nullable', 'array'],
            'instansi_ids.*' => ['integer', 'exists:instansis,id'],
        ];
    }

    protected function prepareForValidation(): void
    {
        // Admin selalu membuat user di instansinya sendiri.
        if ($this->user()->isAdmin()) {
            $this->merge(['instansi_id' => $this->user()->instansi_id]);
        }
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->user()->isAdmin() && ! in_array($this->input('role'), [User::ROLE_GURU, User::ROLE_PEGAWAI], true)) {
                $validator->errors()->add('role', 'Admin hanya dapat membuat akun guru atau pegawai.');
            }

            if ($this->input('role') === User::ROLE_SUPERADMIN) {
                $this->merge(['instansi_id' => null]);
            }
        });
    }
}
