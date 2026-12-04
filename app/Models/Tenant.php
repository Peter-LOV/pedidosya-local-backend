<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modelo Tenant
 *
 * Representa un negocio / restaurante dentro de la arquitectura multitenant.
 * Cada tenant tiene sus propios usuarios, productos y pedidos.
 *
 * Estrategia de multitenancy: Shared Database + Shared Schema
 * con columna tenant_id en todas las tablas de negocio.
 */
class Tenant extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * Atributos que se pueden asignar masivamente.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'slug',
        'domain',
        'is_active',
    ];

    /**
     * Casts de atributos.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Relación: un tenant tiene muchos usuarios.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Scope para obtener solo tenants activos.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
