<?php

namespace App\Http\Requests\Admin;

use App\Models\DiningTable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah meja (route dibatasi role:PENGELOLA).
 */
class TableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isPengelola();
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('number')) {
            $this->merge(['number' => Str::upper(trim((string) $this->input('number')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $table = $this->route('table');
        $creating = ! $table instanceof DiningTable;

        return [
            'number' => [$creating ? 'required' : 'sometimes', 'string', 'regex:/^[A-Z0-9-]{1,10}$/', Rule::unique('tables', 'number')->ignore($table)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'number.regex' => 'Nomor meja 1-10 karakter: huruf, angka, atau tanda hubung (mis. M13).',
            'number.unique' => 'Nomor meja sudah ada.',
        ];
    }
}
