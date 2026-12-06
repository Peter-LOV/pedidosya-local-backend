<?php

namespace App\Http\Requests\User;

use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:120'],
            'email' => [
                'sometimes', 'email', 'max:190',
                Rule::unique('users', 'email')
                    ->where('tenant_id', Tenancy::id())
                    ->ignore($this->route('user')),
            ],
            'password' => ['sometimes', 'string', Password::min(8)],
            'role' => ['sometimes', Rule::in(User::ROLES)],
        ];
    }
}
