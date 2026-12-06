<?php

namespace App\Http\Requests\Auth;

use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Auto-registro de un cliente final dentro del tenant indicado en X-Tenant.
 */
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required', 'email', 'max:190',
                // Email único POR tenant (consulta directa, sin Eloquent).
                Rule::unique('users', 'email')->where('tenant_id', Tenancy::id()),
            ],
            'password' => ['required', 'string', Password::min(8)],
        ];
    }
}
