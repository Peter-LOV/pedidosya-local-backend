<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Support\Facades\Cache;

/**
 * Resuelve el tenant de cada petición con caché (mitigación de latencia).
 *
 * Sin caché, TenantMiddleware haría una consulta a PostgreSQL en CADA request
 * solo para saber de qué negocio es. Con Redis, esa consulta ocurre una vez
 * cada TENANCY_CACHE_TTL segundos. La caché se invalida en Tenant::booted()
 * cuando el negocio se edita, se suspende o se elimina.
 */
class TenantResolver
{
    public function byId(int $id): ?Tenant
    {
        $attributes = Cache::remember(
            self::idKey($id),
            $this->ttl(),
            fn () => Tenant::query()->find($id)?->getAttributes()
        );

        return is_array($attributes) ? (new Tenant)->newFromBuilder($attributes) : null;
    }

    public function bySlug(string $slug): ?Tenant
    {
        $id = Cache::remember(
            self::slugKey($slug),
            $this->ttl(),
            fn () => Tenant::query()->where('slug', $slug)->value('id')
        );

        return $id ? $this->byId((int) $id) : null;
    }

    /** Acepta id numérico o slug (header X-Tenant). */
    public function byIdentifier(string $identifier): ?Tenant
    {
        return ctype_digit($identifier) ? $this->byId((int) $identifier) : $this->bySlug($identifier);
    }

    public static function forget(Tenant $tenant): void
    {
        Cache::forget(self::idKey($tenant->id));
        Cache::forget(self::slugKey($tenant->slug));

        if ($tenant->isDirty('slug') || $tenant->wasChanged('slug')) {
            Cache::forget(self::slugKey((string) $tenant->getOriginal('slug')));
        }
    }

    public static function idKey(int $id): string
    {
        return "tenant:id:{$id}";
    }

    public static function slugKey(string $slug): string
    {
        return "tenant:slug:{$slug}";
    }

    private function ttl(): int
    {
        return (int) config('tenancy.cache_ttl', 600);
    }
}
