<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * TenantSeeder
 *
 * Crea 3 tenants de ejemplo con sus respectivos usuarios administradores.
 * Ideal para probar el aislamiento de datos desde el primer momento.
 */
class TenantSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $tenants = [
            [
                'name' => 'Pizza Roma',
                'slug' => 'pizza-roma',
                'domain' => null,
                'is_active' => true,
                'admin' => [
                    'name' => 'Admin Pizza Roma',
                    'email' => 'admin@pizzaroma.test',
                    'password' => 'password',
                ],
            ],
            [
                'name' => 'Burger House',
                'slug' => 'burger-house',
                'domain' => null,
                'is_active' => true,
                'admin' => [
                    'name' => 'Admin Burger House',
                    'email' => 'admin@burgerhouse.test',
                    'password' => 'password',
                ],
            ],
            [
                'name' => 'Sushi Go',
                'slug' => 'sushi-go',
                'domain' => null,
                'is_active' => true,
                'admin' => [
                    'name' => 'Admin Sushi Go',
                    'email' => 'admin@sushigo.test',
                    'password' => 'password',
                ],
            ],
        ];

        foreach ($tenants as $data) {
            $tenant = Tenant::create([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'domain' => $data['domain'],
                'is_active' => $data['is_active'],
            ]);

            // Crear usuario administrador del tenant
            // Nota: usamos withoutGlobalScopes porque aún no hay contexto de tenant
            User::withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id,
                'name' => $data['admin']['name'],
                'email' => $data['admin']['email'],
                'password' => Hash::make($data['admin']['password']),
                'role' => User::ROLE_ADMIN,
            ]);
        }
    }
}
