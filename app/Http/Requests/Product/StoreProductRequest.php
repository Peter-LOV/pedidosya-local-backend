<?php

namespace App\Http\Requests\Product;

use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'stock' => ['nullable', 'integer', 'min:0'],
            'image_url' => ['nullable', 'url', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            // La categoría debe existir y pertenecer al MISMO tenant (anti-IDOR en FK)
            'category_id' => [
                'nullable', 'integer',
                Rule::exists('categories', 'id')->where(
                    fn ($q) => $q->where('tenant_id', Tenancy::id())->whereNull('deleted_at')
                ),
            ],
            // Relación N:M: solo etiquetas del mismo tenant
            'tag_ids' => ['sometimes', 'array', 'max:20'],
            'tag_ids.*' => [
                'integer', 'distinct',
                Rule::exists('tags', 'id')->where(fn ($q) => $q->where('tenant_id', Tenancy::id())),
            ],
        ];
    }
}
