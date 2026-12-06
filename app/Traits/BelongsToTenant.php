<?php

namespace App\Traits;

use App\Models\Tenant;
use App\Scopes\TenantScope;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trait BelongsToTenant
 *
 * Debe ser usado por TODOS los modelos que pertenezcan a un tenant
 * (User, Category, Product, Order, etc.).
 */
trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        // Al crear un registro, asigna tenant_id desde el contexto actual.
        static::creating(function ($model) {
            if (empty($model->tenant_id) && Tenancy::has()) {
                $model->tenant_id = Tenancy::id();
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
