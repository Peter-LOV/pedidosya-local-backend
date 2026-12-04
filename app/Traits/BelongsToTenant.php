<?php

namespace App\Traits;

use App\Models\Tenant;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trait BelongsToTenant
 *
 * Debe ser usado por TODOS los modelos que pertenezcan a un tenant
 * (User, Product, Order, OrderItem, etc.).
 *
 * Responsabilidades:
 * 1. Aplica automáticamente el Global Scope TenantScope
 * 2. Define la relación belongsTo con Tenant
 * 3. Facilita el acceso al tenant actual
 */
trait BelongsToTenant
{
    /**
     * Boot del trait: aplica el Global Scope.
     */
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        // Al crear un nuevo registro, asigna automáticamente el tenant_id
        // si existe un tenant actual en el contenedor.
        static::creating(function ($model) {
            if (empty($model->tenant_id) && app()->bound('currentTenant')) {
                $model->tenant_id = app('currentTenant')->id;
            }
        });
    }

    /**
     * Relación: este modelo pertenece a un Tenant.
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
