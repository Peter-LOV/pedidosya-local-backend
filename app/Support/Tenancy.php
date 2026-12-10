<?php

namespace App\Support;

use App\Exceptions\TenantNotResolvedException;
use App\Models\Tenant;
use Illuminate\Database\Connection;
use Throwable;

/**
 * Tenancy
 *
 * Punto único de acceso al "tenant actual" de la petición.
 *
 * Mantiene sincronizadas las DOS capas de aislamiento:
 *   1. Aplicación: el TenantScope de Eloquent lee Tenancy::id().
 *   2. Base de datos: la variable de sesión de PostgreSQL app.current_tenant,
 *      que leen las políticas de Row Level Security.
 *
 * La conexión a PostgreSQL es perezosa: si aún no está abierta no se toca;
 * cuando se abra, AppServiceProvider (evento ConnectionEstablished) aplica el
 * contexto vigente. Así /health no abre conexiones innecesarias.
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

    public static function idOrNull(): ?int
    {
        return self::has() ? self::current()->id : null;
    }

    public static function set(Tenant $tenant): void
    {
        app()->instance(self::KEY, $tenant);

        self::syncDatabase($tenant->id);
    }

    public static function forget(): void
    {
        app()->forgetInstance(self::KEY);

        try {
            self::syncDatabase(null);
        } catch (Throwable $e) {
            // Limpiar nunca debe tumbar la petición (p. ej. BD caída en /health).
            report($e);
        }
    }

    /**
     * Ejecuta $callback con el tenant indicado y restaura el contexto anterior.
     * Útil en jobs, comandos y seeders.
     */
    public static function run(Tenant $tenant, callable $callback): mixed
    {
        $previous = self::has() ? self::current() : null;

        self::set($tenant);

        try {
            return $callback($tenant);
        } finally {
            $previous ? self::set($previous) : self::forget();
        }
    }

    /**
     * Aplica el tenant a una conexión recién establecida (la llama AppServiceProvider).
     */
    public static function applyToConnection(Connection $connection): void
    {
        if (self::rlsEnabledFor($connection)) {
            self::writeSetting($connection, self::idOrNull());
        }
    }

    private static function syncDatabase(?int $tenantId): void
    {
        $db = app('db');
        $name = $db->getDefaultConnection();

        // Conexión aún no creada: se sincronizará en ConnectionEstablished.
        if (! array_key_exists($name, $db->getConnections())) {
            return;
        }

        $connection = $db->connection($name);

        if (! self::rlsEnabledFor($connection)) {
            return;
        }

        // Objeto de conexión creado pero PDO todavía sin abrir (lazy): no forzar.
        if (! $connection->getRawPdo() instanceof \PDO) {
            return;
        }

        self::writeSetting($connection, $tenantId);
    }

    private static function rlsEnabledFor(Connection $connection): bool
    {
        return config('tenancy.rls', false) && $connection->getDriverName() === 'pgsql';
    }

    private static function writeSetting(Connection $connection, ?int $tenantId): void
    {
        // set_config(nombre, valor, is_local=false): dura toda la sesión de PostgreSQL.
        $connection->select('select set_config(?, ?, false)', [
            config('tenancy.pg_setting', 'app.current_tenant'),
            $tenantId === null ? '' : (string) $tenantId,
        ]);
    }
}
