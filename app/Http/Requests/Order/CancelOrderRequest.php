<?php

namespace App\Http\Requests\Order;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CancelOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // El cliente puede cancelar sin explicar; el personal debe dejar el motivo
            'reason' => [
                Rule::requiredIf(fn () => ! $this->user()->hasRole(User::ROLE_CLIENTE)),
                'nullable', 'string', 'max:255',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Indica el motivo de la cancelación.',
        ];
    }
}
