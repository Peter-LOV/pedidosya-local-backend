<?php

namespace App\Http\Requests\Order;

use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cuerpo (opcional) de confirm / preparing / ready / on-the-way / delivered.
 */
class OrderTransitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // El rol se valida en la ruta y en OrderStateMachine
    }

    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:255'],

            // Solo lo usa el admin al despachar (en-camino) para asignar un repartidor
            'courier_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->where(
                    fn ($q) => $q->where('tenant_id', Tenancy::id())->where('role', User::ROLE_REPARTIDOR)
                ),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'courier_id.exists' => 'El repartidor indicado no existe en este negocio.',
        ];
    }
}
