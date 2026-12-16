<?php

namespace App\Http\Requests\Public;

use App\Enums\OrderType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Checkout pelanggan. Hanya menu, jumlah, dan catatan yang diterima;
 * harga atau total yang dikirim klien diabaikan.
 */
class StoreOrderRequest extends FormRequest
{
    public const MAX_LINES = 20;

    public const MAX_QUANTITY = 20;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['customer_session' => (string) $this->header('X-Customer-Session')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_session' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{16,64}$/'],
            'idempotency_key' => ['required', 'uuid'],
            'tenant_id' => ['required', 'integer', Rule::exists('tenants', 'id')->whereNull('deleted_at')],
            'type' => ['required', Rule::enum(OrderType::class)],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_LINES],
            'items.*.menu_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.self::MAX_QUANTITY],
            'items.*.note' => ['nullable', 'string', 'max:200'],
            'table_token' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tenant_id' => 'tenant',
            'type' => 'tipe pesanan',
            'items' => 'item pesanan',
            'items.*.menu_id' => 'menu',
            'items.*.quantity' => 'jumlah',
            'items.*.note' => 'catatan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_session.*' => 'Sesi pelanggan tidak valid. Muat ulang halaman.',
            'idempotency_key.*' => 'Kode transaksi tidak valid. Muat ulang halaman.',
            'items.*.menu_id.distinct' => 'Menu yang sama tercantum dua kali.',
        ];
    }
}
