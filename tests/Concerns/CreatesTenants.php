<?php

namespace Tests\Concerns;

use App\Models\Tenant;
use App\Models\User;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

/**
 * Helpers de prueba para escenarios multitenant.
 */
trait CreatesTenants
{
    /**
     * Fija un secreto JWT válido (HS256 exige >= 32 caracteres) para los tests.
     */
    protected function useTestJwtSecret(): void
    {
        config(['jwt.secret' => str_repeat('pedidosya-test-secret-', 4)]);
    }

    protected function makeTenant(string $slug, bool $active = true): Tenant
    {
        return Tenant::create([
            'name' => ucwords(str_replace('-', ' ', $slug)),
            'slug' => $slug,
            'is_active' => $active,
        ]);
    }

    protected function makeUser(Tenant $tenant, string $role = User::ROLE_CLIENTE, ?string $email = null): User
    {
        return User::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'name' => ucfirst($role) . ' ' . $tenant->slug,
            'email' => $email ?? "{$role}@{$tenant->slug}.test",
            'password' => 'password',
            'role' => $role,
        ]);
    }

    /**
     * Las siguientes peticiones del test llevarán el JWT de $user.
     * forgetGuards() evita que el guard conserve al usuario de una petición previa.
     */
    protected function actingWithToken(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . JWTAuth::fromUser($user));
    }
}
