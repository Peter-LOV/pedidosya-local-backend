<?php

namespace App\Http\Requests\User;

use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // El acceso lo controla el middleware role:admin
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required', 'email', 'max:190',
                Rule::unique('users', 'email')->where('tenant_id', Tenancy::id()),
            ],
            'password' => ['required', 'string', Password::min(8)],
            'role' => ['required', Rule::in(User::ROLES)],
        ];
    }
}
