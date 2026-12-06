<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * TenantSeeder (Sprint 2)
 *
 * Crea 3 tenants y, por cada uno, un usuario de cada rol.
 * Contraseña de todos: "password".
 *
 * Emails: {rol}@{dominio}.test  -> admin@pizzaroma.test, cocina@pizzaroma.test, ...
 */
class TenantSeeder extends Seeder
{
    public function run(): void
    {
        $tenants = [
            ['name' => 'Pizza Roma',   'slug' => 'pizza-roma',   'mail' => 'pizzaroma'],
            ['name' => 'Burger House', 'slug' => 'burger-house', 'mail' => 'burgerhouse'],
            ['name' => 'Sushi Go',     'slug' => 'sushi-go',     'mail' => 'sushigo'],
        ];

        foreach ($tenants as $data) {
            $tenant = Tenant::create([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'domain' => null,
                'is_active' => true,
            ]);

            foreach (User::ROLES as $role) {
                // withoutGlobalScopes + tenant_id explícito: el seeder corre sin contexto de tenant.
                User::withoutGlobalScopes()->create([
                    'tenant_id' => $tenant->id,
                    'name' => ucfirst($role) . ' ' . $data['name'],
                    'email' => "{$role}@{$data['mail']}.test",
                    'password' => 'password',
                    'role' => $role,
                ]);
            }
        }
    }
}
