<?php

namespace App\Http\Requests\Category;

use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role:admin lo controla el middleware de la ruta
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required', 'string', 'max:100',
                // Nombre único dentro del tenant, ignorando las eliminadas (soft delete)
                Rule::unique('categories', 'name')->where(
                    fn ($q) => $q->where('tenant_id', Tenancy::id())->whereNull('deleted_at')
                ),
            ],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
