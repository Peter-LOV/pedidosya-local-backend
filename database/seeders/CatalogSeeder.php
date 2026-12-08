<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use App\Support\Tenancy;
use Illuminate\Database\Seeder;

/**
 * CatalogSeeder (Sprint 3)
 *
 * Menú de ejemplo para cada tenant. Se establece el contexto con Tenancy::set()
 * para que BelongsToTenant asigne tenant_id automáticamente (prueba del trait).
 *
 * Cada negocio incluye un producto INACTIVO para probar la visibilidad por rol.
 */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->catalog() as $slug => $categories) {
            $tenant = Tenant::where('slug', $slug)->first();

            if (! $tenant) {
                continue;
            }

            Tenancy::set($tenant);

            foreach ($categories as $position => $data) {
                $category = Category::create([
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'sort_order' => $position,
                    'is_active' => true,
                ]);

                foreach ($data['products'] as $item) {
                    Product::create([
                        'category_id' => $category->id,
                        'name' => $item['name'],
                        'description' => $item['description'] ?? null,
                        'price' => $item['price'],
                        'stock' => $item['stock'] ?? null,
                        'is_active' => $item['active'] ?? true,
                    ]);
                }
            }

            Tenancy::forget();
        }
    }

    private function catalog(): array
    {
        return [
            'pizza-roma' => [
                ['name' => 'Pizzas', 'description' => 'Masa artesanal al horno de leña', 'products' => [
                    ['name' => 'Margarita', 'price' => 8.50, 'description' => 'Tomate, mozzarella y albahaca'],
                    ['name' => 'Pepperoni', 'price' => 9.90, 'description' => 'Mozzarella y pepperoni'],
                    ['name' => 'Cuatro Quesos', 'price' => 10.50],
                    ['name' => 'Hawaiana', 'price' => 9.50, 'active' => false],
                ]],
                ['name' => 'Bebidas', 'products' => [
                    ['name' => 'Cola 500 ml', 'price' => 1.50, 'stock' => 50],
                    ['name' => 'Agua mineral', 'price' => 1.00, 'stock' => 0],
                ]],
                ['name' => 'Postres', 'products' => [
                    ['name' => 'Tiramisú', 'price' => 4.00],
                ]],
            ],
            'burger-house' => [
                ['name' => 'Hamburguesas', 'products' => [
                    ['name' => 'Clásica', 'price' => 6.50],
                    ['name' => 'Doble queso', 'price' => 8.50],
                    ['name' => 'BBQ', 'price' => 8.00],
                    ['name' => 'Vegana', 'price' => 7.50, 'active' => false],
                ]],
                ['name' => 'Acompañamientos', 'products' => [
                    ['name' => 'Papas fritas', 'price' => 2.50],
                    ['name' => 'Aros de cebolla', 'price' => 3.00],
                ]],
                ['name' => 'Bebidas', 'products' => [
                    ['name' => 'Limonada', 'price' => 2.00],
                    ['name' => 'Cola 500 ml', 'price' => 1.50],
                ]],
            ],
            'sushi-go' => [
                ['name' => 'Rolls', 'products' => [
                    ['name' => 'California', 'price' => 7.50],
                    ['name' => 'Philadelphia', 'price' => 8.00],
                    ['name' => 'Tempura', 'price' => 8.50, 'active' => false],
                ]],
                ['name' => 'Nigiri', 'products' => [
                    ['name' => 'Salmón', 'price' => 5.00],
                    ['name' => 'Atún', 'price' => 5.50],
                ]],
                ['name' => 'Bebidas', 'products' => [
                    ['name' => 'Té verde', 'price' => 2.00],
                ]],
            ],
        ];
    }
}
