<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            TenantSeeder::class,   // Sprint 1-2: tenants + usuarios por rol
            CatalogSeeder::class,  // Sprint 3: categorías y productos
            OrderSeeder::class,    // Sprint 4: direcciones y pedidos de ejemplo
        ]);
    }
}
