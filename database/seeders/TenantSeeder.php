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
            ['name' => 'Pizza Roma',   'slug' => 'pizza-roma',   'mail' => 'pizzaroma',   'fee' => 1.50],
            ['name' => 'Burger House', 'slug' => 'burger-house', 'mail' => 'burgerhouse', 'fee' => 1.00],
            ['name' => 'Sushi Go',     'slug' => 'sushi-go',     'mail' => 'sushigo',     'fee' => 2.00],
        ];

        foreach ($tenants as $data) {
            $tenant = Tenant::create([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'domain' => null,
                'phone' => '02-2' . random_int(100000, 999999),
                'is_active' => true,
                // RF-01.4: configuración del negocio en JSONB
                'settings' => [
                    'delivery_fee' => $data['fee'],
                    'min_order' => 5,
                    'is_open' => true,
                    'opening_hours' => [
                        'lun' => '11:00-22:00', 'mar' => '11:00-22:00', 'mie' => '11:00-22:00',
                        'jue' => '11:00-22:00', 'vie' => '11:00-23:00', 'sab' => '12:00-23:00', 'dom' => 'cerrado',
                    ],
                    'delivery_zone' => ['radius_km' => 5, 'neighborhoods' => ['Centro', 'Norte']],
                ],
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
