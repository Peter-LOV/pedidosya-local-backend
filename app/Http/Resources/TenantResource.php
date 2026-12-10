<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TenantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'domain' => $this->domain,
            'phone' => $this->phone,
            'logo_url' => $this->logo_url,
            'is_active' => $this->is_active,
            'is_open' => $this->isOpen(),
            'delivery_fee' => number_format($this->deliveryFee(), 2, '.', ''),
            'settings' => (object) ($this->settings ?? []),
        ];
    }
}
