<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

/**
 * Modelo User
 *
 * Cada usuario pertenece a un Tenant (BelongsToTenant) y puede emitir
 * tokens JWT (JWTSubject). El token incluye tenant_id y role como claims
 * informativos; la autorización real siempre se hace con los datos de BD.
 */
class User extends Authenticatable implements JWTSubject
{
    use HasFactory, Notifiable, BelongsToTenant;

    public const ROLE_ADMIN = 'admin';
    public const ROLE_COCINA = 'cocina';
    public const ROLE_REPARTIDOR = 'repartidor';
    public const ROLE_CLIENTE = 'cliente';

    public const ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_COCINA,
        self::ROLE_REPARTIDOR,
        self::ROLE_CLIENTE,
    ];

    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'password',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(self::ROLE_ADMIN);
    }

    /* ---------------- JWTSubject ---------------- */

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims(): array
    {
        return [
            'tenant_id' => $this->tenant_id,
            'role' => $this->role,
        ];
    }
}
