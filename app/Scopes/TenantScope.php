<?php

namespace App\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * TenantScope
 *
 * Global Scope que filtra automáticamente todas las consultas
 * por el tenant_id del usuario autenticado o del tenant
 * inyectado en el contenedor (app('currentTenant')).
 *
 * Este es el corazón del aislamiento de datos (RF-07 y RNF-02).
 */
class TenantScope implements Scope
{
    /**
     * Aplica el scope a la consulta Eloquent.
     */
    public function apply(Builder $builder, Model $model): void
    {
        // Prioridad 1: Tenant inyectado manualmente (útil para jobs, comandos, tests)
        if (app()->bound('currentTenant')) {
            $builder->where($model->getTable() . '.tenant_id', app('currentTenant')->id);
            return;
        }

        // Prioridad 2: Usuario autenticado
        if (auth()->check() && auth()->user()->tenant_id) {
            $builder->where($model->getTable() . '.tenant_id', auth()->user()->tenant_id);
            return;
        }

        // Si no hay contexto de tenant, no se aplica filtro
        // (esto permite consultas administrativas globales si se necesita en el futuro)
        // En producción se recomienda lanzar una excepción en este punto.
    }
}
