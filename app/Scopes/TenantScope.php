<?php

namespace App\Scopes;

use App\Exceptions\TenantNotResolvedException;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * TenantScope (Sprint 2: modo estricto / fail-closed)
 *
 * Filtra automáticamente todas las consultas por tenant_id.
 *
 * Orden de resolución del contexto:
 *  1. Tenant inyectado en el contenedor (Tenancy / app('currentTenant')).
 *     Lo establece TenantMiddleware en cada petición HTTP.
 *  2. Usuario ya cargado en el guard (hasUser, NO dispara consultas,
 *     así evitamos recursión infinita al autenticar con JWT).
 *
 * Si no hay contexto se lanza TenantNotResolvedException en lugar de
 * devolver datos de todos los tenants. Para consultas administrativas
 * globales usa explícitamente ->withoutGlobalScopes().
 */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (Tenancy::has()) {
            $builder->where($model->getTable() . '.tenant_id', Tenancy::id());
            return;
        }

        $guard = auth()->guard();

        if (method_exists($guard, 'hasUser') && $guard->hasUser() && $guard->user()->tenant_id) {
            $builder->where($model->getTable() . '.tenant_id', $guard->user()->tenant_id);
            return;
        }

        throw new TenantNotResolvedException();
    }
}
