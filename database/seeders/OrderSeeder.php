<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Models\Address;
use App\Models\Order;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\OrderService;
use App\Services\OrderStatusService;
use App\Support\Tenancy;
use Illuminate\Database\Seeder;

/**
 * OrderSeeder (Sprint 5)
 *
 * Genera por tenant 9 pedidos en distintos estados usando los servicios reales
 * (OrderService + OrderStatusService), de modo que cada pedido tiene su historial
 * y sus marcas de tiempo, y se prueba el flujo completo con los actores correctos.
 *
 *   2 pendientes · 1 confirmado · 1 en preparación · 1 listo
 *   1 en camino · 2 entregados · 1 cancelado
 */
class OrderSeeder extends Seeder
{
    public function run(): void
    {
        $orders = app(OrderService::class);
        $status = app(OrderStatusService::class);

        foreach (Tenant::all() as $tenant) {
            Tenancy::set($tenant);

            $cliente = User::query()->where('role', User::ROLE_CLIENTE)->first();
            $cocina = User::query()->where('role', User::ROLE_COCINA)->first();
            $repartidor = User::query()->where('role', User::ROLE_REPARTIDOR)->first();

            $products = Product::query()
                ->active()
                ->where(fn ($q) => $q->whereNull('stock')->orWhere('stock', '>', 0))
                ->orderBy('id')
                ->take(3)
                ->get();

            if (! $cliente || ! $cocina || ! $repartidor || $products->count() < 3) {
                Tenancy::forget();
                continue;
            }

            $address = Address::create([
                'user_id' => $cliente->id,
                'label' => 'Casa',
                'address_line' => 'Av. Principal 123 y Calle 5',
                'reference' => 'Casa blanca con portón negro',
                'phone' => '0991234567',
                'is_default' => true,
            ]);

            $make = fn (int $a, ?int $b = null) => $orders->create($cliente, [
                'address_id' => $address->id,
                'notes' => 'Pedido de ejemplo',
                'items' => array_values(array_filter([
                    ['product_id' => $products[$a]->id, 'quantity' => 1 + ($a % 2)],
                    $b !== null ? ['product_id' => $products[$b]->id, 'quantity' => 1] : null,
                ])),
            ]);

            // Quién ejecuta cada paso del flujo
            $steps = [
                OrderStatus::Confirmado->value => $cocina,
                OrderStatus::EnPreparacion->value => $cocina,
                OrderStatus::Listo->value => $cocina,
                OrderStatus::EnCamino->value => $repartidor,
                OrderStatus::Entregado->value => $repartidor,
            ];

            $advance = function (Order $order, OrderStatus $target) use ($status, $steps) {
                foreach ($steps as $value => $actor) {
                    $next = OrderStatus::from($value);
                    $status->transition($order, $next, $actor);

                    if ($next === $target) {
                        break;
                    }
                }
            };

            $make(0, 1);                                       // pendiente
            $make(2);                                          // pendiente
            $advance($make(0), OrderStatus::Confirmado);       // confirmado
            $advance($make(1, 2), OrderStatus::EnPreparacion); // en preparación
            $advance($make(2), OrderStatus::Listo);            // listo
            $advance($make(0, 2), OrderStatus::EnCamino);      // en camino
            $advance($make(1), OrderStatus::Entregado);        // entregado
            $advance($make(0, 1), OrderStatus::Entregado);     // entregado

            $status->transition($make(2), OrderStatus::Cancelado, $cliente, [
                'reason' => 'Me equivoqué de dirección',
            ]);                                                // cancelado

            Tenancy::forget();
        }
    }
}
