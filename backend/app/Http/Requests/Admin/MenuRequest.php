<?php

namespace App\Http\Requests\Admin;

use App\Models\Menu;
use App\Models\Tenant;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Tambah menu (POST /admin/tenants/{tenant}/menus) dan ubah menu (PATCH /admin/menus/{menu}).
 */
class MenuRequest extends FormRequest
{
    public function authorize(): Response
    {
        $menu = $this->route('menu');

        return $menu instanceof Menu
            ? Gate::inspect('update', $menu)
            : Gate::inspect('manageMenus', $this->route('tenant'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $menu = $this->route('menu');
        $creating = ! $menu instanceof Menu;
        $tenantId = $creating ? $this->route('tenant')?->getKey() : $menu->tenant_id;
        $required = $creating ? 'required' : 'sometimes';

        return [
            'name' => [
                $required, 'string', 'max:100',
                Rule::unique('menus', 'name')
                    ->where('tenant_id', $tenantId)
                    ->whereNull('deleted_at')
                    ->ignore($menu),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'price' => [$required, 'integer', 'min:100', 'max:1000000'],
            'is_available' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama menu',
            'description' => 'deskripsi',
            'price' => 'harga',
            'is_available' => 'ketersediaan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'Nama menu sudah ada di tenant ini.',
        ];
    }
}
