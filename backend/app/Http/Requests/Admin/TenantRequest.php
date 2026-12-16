<?php

namespace App\Http\Requests\Admin;

use App\Models\Tenant;
use App\Payments\PaymentGatewayManager;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Tambah (POST) dan ubah sebagian (PATCH) tenant. Khusus pengelola.
 */
class TenantRequest extends FormRequest
{
    public function authorize(): Response
    {
        $tenant = $this->route('tenant');

        return $tenant instanceof Tenant
            ? Gate::inspect('update', $tenant)
            : Gate::inspect('create', Tenant::class);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => Str::upper(trim((string) $this->input('code')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenant = $this->route('tenant');
        $creating = ! $tenant instanceof Tenant;
        $required = $creating ? 'required' : 'sometimes';

        return [
            'code' => [$required, 'string', 'regex:/^[A-Z0-9]{2,10}$/', Rule::unique('tenants', 'code')->ignore($tenant)],
            'name' => [$required, 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'busy_threshold' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'full_threshold' => ['sometimes', 'integer', 'min:2', 'max:200'],
            'default_estimate_minutes' => ['sometimes', 'integer', 'min:1', 'max:180'],

            // Pembayaran (merchant milik tenant). Server key hanya bisa ditulis, tidak pernah dikirim balik.
            'payment_provider' => ['sometimes', 'nullable', Rule::in(PaymentGatewayManager::PROVIDERS)],
            'payment_merchant_id' => ['sometimes', 'nullable', 'string', 'max:100'],
            'payment_server_key' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Ambang Penuh harus lebih besar dari ambang Ramai, termasuk saat hanya salah satu yang diubah.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->hasAny(['busy_threshold', 'full_threshold'])) {
                return;
            }

            $tenant = $this->route('tenant');
            $busy = (int) $this->input('busy_threshold', $tenant?->busy_threshold ?? config('kantin.default_busy_threshold'));
            $full = (int) $this->input('full_threshold', $tenant?->full_threshold ?? config('kantin.default_full_threshold'));

            if ($full <= $busy) {
                $validator->errors()->add('full_threshold', 'Ambang Penuh harus lebih besar dari ambang Ramai.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => 'kode tenant',
            'name' => 'nama tenant',
            'description' => 'deskripsi',
            'default_estimate_minutes' => 'estimasi bawaan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'Kode tenant 2-10 karakter, hanya huruf kapital dan angka (mis. T09).',
        ];
    }
}
