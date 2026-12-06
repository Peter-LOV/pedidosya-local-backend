<?php

namespace App\Support;

use App\Exceptions\TenantNotResolvedException;
use App\Models\Tenant;

/**
 * Tenancy
 *
 * Punto único de acceso al "tenant actual" de la petición.
 * Centraliza el uso de app('currentTenant') para que el scope,
 * los Form Requests y los controladores no repitan lógica.
 */
class Tenancy
{
    public const KEY = 'currentTenant';

    public static function has(): bool
    {
        return app()->bound(self::KEY);
    }

    /**
     * Devuelve el tenant actual o lanza excepción si no hay contexto.
     */
    public static function current(): Tenant
    {
        if (! self::has()) {
            throw new TenantNotResolvedException();
        }

        return app(self::KEY);
    }

    public static function id(): int
    {
        return self::current()->id;
    }

    public static function set(Tenant $tenant): void
    {
        app()->instance(self::KEY, $tenant);
    }

    public static function forget(): void
    {
        app()->forgetInstance(self::KEY);
    }
}
