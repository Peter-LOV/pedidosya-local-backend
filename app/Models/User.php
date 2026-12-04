<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Modelo User
 *
 * Usuarios del sistema. Cada usuario pertenece obligatoriamente a un Tenant.
 * El trait BelongsToTenant aplica automáticamente el Global Scope de aislamiento.
 */
class User extends Authenticatable
{
    use HasFactory, Notifiable, BelongsToTenant;

    /**
     * Atributos asignables masivamente.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'password',
        'role', // admin | cocina | repartidor | cliente
    ];

    /**
     * Atributos ocultos en serialización.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Casts de atributos.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    /**
     * Roles disponibles en el sistema (por tenant).
     */
    public const ROLE_ADMIN = 'admin';
    public const ROLE_COCINA = 'cocina';
    public const ROLE_REPARTIDOR = 'repartidor';
    public const ROLE_CLIENTE = 'cliente';

    /**
     * Verificar si el usuario tiene un rol específico.
     */
    public function hasRole(string $role): bool
    {
        return $this->role === $role;
    }

    /**
     * Verificar si el usuario es administrador del tenant.
     */
    public function isAdmin(): bool
    {
        return $this->hasRole(self::ROLE_ADMIN);
    }
}
