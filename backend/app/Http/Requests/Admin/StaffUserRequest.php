<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Tambah (POST) dan ubah (PATCH) akun staf tenant. Route dibatasi role:PENGELOLA.
 */
class StaffUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isPengelola();
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('username')) {
            $this->merge(['username' => Str::lower(trim((string) $this->input('username')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->route('user');
        $creating = ! $user instanceof User;
        $required = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:100'],
            'username' => [$required, 'string', 'regex:/^[a-z0-9._-]{3,50}$/', Rule::unique('users', 'username')->ignore($user)],
            'email' => ['sometimes', 'nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'tenant_id' => [$required, 'integer', Rule::exists('tenants', 'id')->whereNull('deleted_at')],
            'password' => $creating
                ? ['required', 'string', 'min:8', 'max:255']
                : ['sometimes', 'nullable', 'string', 'min:8', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama',
            'tenant_id' => 'tenant',
            'password' => 'kata sandi',
            'is_active' => 'status akun',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'username.regex' => 'Username 3-50 karakter: huruf kecil, angka, titik, garis bawah, atau tanda hubung.',
            'username.unique' => 'Username sudah dipakai.',
        ];
    }
}
