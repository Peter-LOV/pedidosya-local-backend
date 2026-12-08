<?php

namespace App\Http\Requests\Order;

use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role:cliente lo controla el middleware de la ruta
    }

    public function rules(): array
    {
        $tenantId = Tenancy::id();

        return [
            // La dirección debe ser del propio cliente (y del mismo tenant)
            'address_id' => [
                'required', 'integer',
                Rule::exists('addresses', 'id')->where(
                    fn ($q) => $q->where('tenant_id', $tenantId)->where('user_id', $this->user()->id)
                ),
            ],
            'notes' => ['nullable', 'string', 'max:500'],

            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => [
                'required', 'integer', 'distinct',
                // Producto del mismo tenant, activo y no eliminado
                Rule::exists('products', 'id')->where(
                    fn ($q) => $q->where('tenant_id', $tenantId)->where('is_active', true)->whereNull('deleted_at')
                ),
            ],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'El pedido debe incluir al menos un producto.',
            'items.*.product_id.exists' => 'El producto seleccionado no existe o no está disponible.',
            'items.*.product_id.distinct' => 'No repitas el mismo producto: ajusta la cantidad.',
            'address_id.exists' => 'La dirección seleccionada no existe.',
        ];
    }
}
