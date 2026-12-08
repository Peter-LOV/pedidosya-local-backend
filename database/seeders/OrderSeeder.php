<?php

namespace Database\Seeders;

use App\Models\Address;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\OrderService;
use App\Support\Tenancy;
use Illuminate\Database\Seeder;

/**
 * OrderSeeder (Sprint 4)
 *
 * Por cada tenant: una dirección para el cliente y dos pedidos pendientes
 * creados con OrderService (así se prueba también la lógica real de negocio).
 */
class OrderSeeder extends Seeder
{
    public function run(): void
    {
        $service = app(OrderService::class);

        foreach (Tenant::all() as $tenant) {
            Tenancy::set($tenant);

            $cliente = User::query()->where('role', User::ROLE_CLIENTE)->first();

            $products = Product::query()
                ->active()
                ->where(fn ($q) => $q->whereNull('stock')->orWhere('stock', '>', 0))
                ->orderBy('id')
                ->take(3)
                ->get();

            if ($cliente && $products->count() >= 3) {
                $address = Address::create([
                    'user_id' => $cliente->id,
                    'label' => 'Casa',
                    'address_line' => 'Av. Principal 123 y Calle 5',
                    'reference' => 'Casa blanca con portón negro',
                    'phone' => '0991234567',
                    'is_default' => true,
                ]);

                $service->create($cliente, [
                    'address_id' => $address->id,
                    'notes' => 'Sin cebolla, por favor',
                    'items' => [
                        ['product_id' => $products[0]->id, 'quantity' => 2],
                        ['product_id' => $products[1]->id, 'quantity' => 1],
                    ],
                ]);

                $service->create($cliente, [
                    'address_id' => $address->id,
                    'items' => [
                        ['product_id' => $products[2]->id, 'quantity' => 1],
                    ],
                ]);
            }

            Tenancy::forget();
        }
    }
}
