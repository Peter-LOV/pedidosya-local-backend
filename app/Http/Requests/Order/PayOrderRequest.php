<?php

namespace App\Http\Requests\Order;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /orders/{order}/pay
 *
 * Nunca se reciben números de tarjeta: el front tokeniza la tarjeta con la
 * pasarela y envía solo el token (card_token).
 */
class PayOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // El rol y la propiedad del pedido se validan en OrderStateMachine
    }

    public function rules(): array
    {
        return [
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'card_token' => [
                Rule::requiredIf(fn () => $this->input('method') === PaymentMethod::Tarjeta->value),
                'nullable', 'string', 'max:100',
            ],
            'reference' => ['nullable', 'string', 'max:100'], // nº de comprobante de transferencia
        ];
    }

    public function messages(): array
    {
        return [
            'method.required' => 'Indica el método de pago.',
            'card_token.required' => 'Para pagar con tarjeta envía el token generado por la pasarela.',
        ];
    }
}
