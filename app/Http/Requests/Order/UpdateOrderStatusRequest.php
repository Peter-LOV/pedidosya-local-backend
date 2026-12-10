<?php

namespace App\Http\Requests\Order;

use App\Enums\OrderStatus;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PUT /orders/{order}/status  ("Avanzar flujo")
 *
 * Endpoint genérico equivalente a los explícitos (confirm, preparing...).
 * "pagado" no se acepta aquí: solo se llega a ese estado cobrando (POST /pay).
 */
class UpdateOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $allowed = array_filter(
            OrderStatus::cases(),
            fn (OrderStatus $s) => ! in_array($s, [OrderStatus::Pendiente, OrderStatus::Pagado], true)
        );

        return [
            'status' => ['required', Rule::in(array_map(fn (OrderStatus $s) => $s->value, $allowed))],
            'note' => ['nullable', 'string', 'max:255'],
            'reason' => [
                // Igual que /cancel: el personal debe dejar el motivo
                Rule::requiredIf(fn () => $this->input('status') === OrderStatus::Cancelado->value
                    && ! $this->user()->hasRole(User::ROLE_CLIENTE)),
                'nullable', 'string', 'max:255',
            ],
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
            'status.in' => 'Estado no válido. Para marcar un pedido como pagado usa POST /orders/{id}/pay.',
            'reason.required' => 'Indica el motivo de la cancelación.',
            'courier_id.exists' => 'El repartidor indicado no existe en este negocio.',
        ];
    }
}
