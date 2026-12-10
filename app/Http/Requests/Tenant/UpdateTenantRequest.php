<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PATCH /tenant  (RF-01.4: configurar datos del negocio, solo admin)
 *
 * Los campos de settings se guardan en la columna JSONB de PostgreSQL.
 * Ejemplo:
 * {
 *   "name": "Pizza Roma Centro",
 *   "phone": "0991234567",
 *   "settings": {
 *     "delivery_fee": 1.75,
 *     "min_order": 5,
 *     "is_open": true,
 *     "opening_hours": {"lun": "11:00-22:00", "dom": "cerrado"},
 *     "delivery_zone": {"radius_km": 5, "neighborhoods": ["Centro", "La Mariscal"]}
 *   }
 * }
 */
class UpdateTenantRequest extends FormRequest
{
    private const DAYS = ['lun', 'mar', 'mie', 'jue', 'vie', 'sab', 'dom'];

    public function authorize(): bool
    {
        return true; // role:admin en la ruta
    }

    public function rules(): array
    {
        $rules = [
            'name' => ['sometimes', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'logo_url' => ['sometimes', 'nullable', 'url', 'max:500'],

            'settings' => ['sometimes', 'array:delivery_fee,min_order,is_open,opening_hours,delivery_zone'],
            'settings.delivery_fee' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'settings.min_order' => ['sometimes', 'numeric', 'min:0', 'max:10000'],
            'settings.is_open' => ['sometimes', 'boolean'],
            'settings.opening_hours' => ['sometimes', 'array:' . implode(',', self::DAYS)],
            'settings.delivery_zone' => ['sometimes', 'array:radius_km,neighborhoods'],
            'settings.delivery_zone.radius_km' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'settings.delivery_zone.neighborhoods' => ['sometimes', 'array', 'max:100'],
            'settings.delivery_zone.neighborhoods.*' => ['string', 'max:100'],
        ];

        foreach (self::DAYS as $day) {
            // "11:00-22:00" o "cerrado"
            $rules["settings.opening_hours.{$day}"] = [
                'sometimes', 'string',
                'regex:/^(cerrado|([01]\d|2[0-3]):[0-5]\d-([01]\d|2[0-3]):[0-5]\d)$/',
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'settings.opening_hours.*.regex' => 'Usa el formato HH:MM-HH:MM o "cerrado".',
        ];
    }
}
