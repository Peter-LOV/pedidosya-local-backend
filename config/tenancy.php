<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Row Level Security (PostgreSQL)
    |--------------------------------------------------------------------------
    | Segunda capa de aislamiento, debajo del TenantScope de Eloquent.
    | Cuando está activo, cada vez que se fija el tenant de la petición se
    | ejecuta en la sesión de PostgreSQL:
    |
    |     SELECT set_config('app.current_tenant', '<id>', false)
    |
    | y las políticas RLS (migración 2026_12_09_000006) filtran las filas por
    | tenant_id incluso si alguien escribe SQL crudo o usa withoutGlobalScopes().
    |
    | IMPORTANTE: los SUPERUSER de PostgreSQL ignoran RLS. Conéctate con un rol
    | normal (ver docker/postgres/init/01-roles.sql).
    */
    'rls' => (bool) env('TENANCY_RLS', true),

    /* Nombre de la variable de sesión que leen las políticas RLS */
    'pg_setting' => 'app.current_tenant',

    /*
    |--------------------------------------------------------------------------
    | Caché del tenant (latencia)
    |--------------------------------------------------------------------------
    | TenantMiddleware resuelve el negocio en CADA petición. Con caché (Redis)
    | se evita una consulta a PostgreSQL por request. Se invalida sola cuando
    | el tenant se modifica (Tenant::booted).
    */
    'cache_ttl' => (int) env('TENANCY_CACHE_TTL', 600),

];
