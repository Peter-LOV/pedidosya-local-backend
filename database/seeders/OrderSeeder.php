<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Address;
use App\Models\Order;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\OrderService;
use App\Services\OrderStatusService;
use App\Services\PaymentService;
use App\Support\Tenancy;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * OrderSeeder (Sprint 6)
 *
 * Genera por tenant pedidos en todos los estados usando los servicios REALES
 * (OrderService + PaymentService + OrderStatusService): cada pedido tiene su
 * historial, su pago y sus marcas de tiempo, y cada paso lo ejecuta el rol correcto.
 *
 *   2 pendientes (uno con un pago rechazado) · 1 pagado · 1 confirmado
 *   1 en preparación · 1 listo · 1 en camino · 3 entregados · 1 cancelado (reembolsado)
 *
 * Los entregados se reparten en días anteriores con tiempos realistas para que
 * GET /dashboard muestre series y promedios con sentido.
 */
class OrderSeeder extends Seeder
{
    public function run(): void
    {
        $orders = app(OrderService::class);
        $payments = app(PaymentService::class);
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

            $pay = fn (Order $order, PaymentMethod $method = PaymentMethod::Tarjeta, string $token = 'tok_visa')
                => $payments->pay($order, $cliente, $method, ['card_token' => $token])[1];

            // Quién ejecuta cada paso posterior al pago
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
                    $order = $status->transition($order, $next, $actor);

                    if ($next === $target) {
                        break;
                    }
                }

                return $order;
            };

            $make(0, 1);                                                              // pendiente
            $payments->pay($make(2), $cliente, PaymentMethod::Tarjeta, ['card_token' => 'tok_rechazada']); // pendiente + pago rechazado
            $pay($make(1));                                                           // pagado
            $advance($pay($make(0)), OrderStatus::Confirmado);                         // confirmado
            $advance($pay($make(1, 2), PaymentMethod::Transferencia), OrderStatus::EnPreparacion);
            $advance($pay($make(2)), OrderStatus::Listo);                              // listo
            $advance($pay($make(0, 2), PaymentMethod::Efectivo), OrderStatus::EnCamino);

            foreach ([1, 2, 4] as $daysAgo) {                                          // entregados
                $delivered = $advance($pay($make($daysAgo % 3, ($daysAgo + 1) % 3)), OrderStatus::Entregado);
                $this->backdate($delivered, $daysAgo);
            }

            $status->transition($pay($make(2)), OrderStatus::Cancelado, $cliente, [
                'reason' => 'Me equivoqué de dirección',
            ]);                                                                       // cancelado + reembolso

            Tenancy::forget();
        }
    }

    /**
     * Mueve el pedido $daysAgo días atrás con una línea de tiempo creíble:
     * pago +2 min, confirmado +4, en preparación +6, listo +24, en camino +28, entregado +47.
     */
    private function backdate(Order $order, int $daysAgo): void
    {
        $base = now()->subDays($daysAgo)->setTime(13, 0)->addMinutes($order->id % 50);

        DB::table('orders')->where('id', $order->id)->update([
            'created_at' => $base,
            'paid_at' => $base->copy()->addMinutes(2),
            'confirmed_at' => $base->copy()->addMinutes(4),
            'preparing_at' => $base->copy()->addMinutes(6),
            'ready_at' => $base->copy()->addMinutes(24),
            'on_the_way_at' => $base->copy()->addMinutes(28),
            'delivered_at' => $base->copy()->addMinutes(47),
            'updated_at' => $base->copy()->addMinutes(47),
        ]);

        DB::table('payments')->where('order_id', $order->id)->update([
            'created_at' => $base->copy()->addMinutes(2),
            'updated_at' => $base->copy()->addMinutes(2),
        ]);
    }
}
