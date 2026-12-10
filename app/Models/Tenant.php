<?php

namespace App\Models;

use App\Support\TenantResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Modelo Tenant
 *
 * Representa un negocio / restaurante dentro de la arquitectura multitenant.
 * Cada tenant tiene sus propios usuarios, productos y pedidos.
 *
 * Estrategia: Shared Database + Shared Schema con columna tenant_id,
 * reforzada con Row Level Security de PostgreSQL.
 *
 * settings (JSONB) guarda la configuración del negocio (RF-01.4):
 *   {
 *     "delivery_fee": 1.5,
 *     "is_open": true,
 *     "opening_hours": {"lun": "11:00-22:00", ...},
 *     "delivery_zone": {"radius_km": 5, "neighborhoods": ["Centro", "Norte"]},
 *     "min_order": 5
 *   }
 */
class Tenant extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'domain',
        'phone',
        'logo_url',
        'settings',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'settings' => 'array',
    ];

    protected $attributes = [
        'settings' => '{}',
    ];

    /**
     * Cualquier cambio del negocio invalida su caché (TenantResolver).
     * Ej.: si el negocio se suspende, la siguiente petición ya lo ve suspendido.
     */
    protected static function booted(): void
    {
        $flush = fn (Tenant $tenant) => TenantResolver::forget($tenant);

        static::saved($flush);
        static::deleted($flush);
        static::restored($flush);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Lee una opción de settings con notación de punto: setting('delivery_zone.radius_km') */
    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings ?? [], $key, $default);
    }

    /** Costo de envío propio del negocio o el global de config/orders.php */
    public function deliveryFee(): float
    {
        return (float) $this->setting('delivery_fee', config('orders.delivery_fee', 0));
    }

    public function isOpen(): bool
    {
        return (bool) $this->setting('is_open', true);
    }
}
