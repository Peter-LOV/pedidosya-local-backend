<?php

namespace Tests\Concerns;

use App\Enums\OrderStatus;
use App\Models\Address;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Helpers de prueba para catálogo y pedidos.
 * Se crean con withoutGlobalScopes() porque los tests no tienen contexto de tenant.
 */
trait CreatesOrders
{
    protected function makeProduct(
        Tenant $tenant,
        string $name = 'Margarita',
        string $price = '8.50',
        ?int $stock = null,
        bool $active = true
    ): Product {
        return Product::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'price' => $price,
            'stock' => $stock,
            'is_active' => $active,
        ]);
    }

    protected function makeAddress(Tenant $tenant, User $user, bool $default = true): Address
    {
        return Address::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'label' => 'Casa',
            'address_line' => 'Av. Siempre Viva 742',
            'reference' => 'Frente al parque',
            'phone' => '0991234567',
            'is_default' => $default,
        ]);
    }

    /**
     * Crea un pedido directamente en BD con el estado indicado (para probar listados y transiciones).
     */
    protected function makeOrder(
        Tenant $tenant,
        User $customer,
        OrderStatus $status = OrderStatus::Pendiente,
        ?User $courier = null,
        ?Product $product = null,
        int $quantity = 2
    ): Order {
        $product ??= $this->makeProduct($tenant, 'Item ' . Str::random(4), '5.00');
        $total = number_format(((float) $product->price) * $quantity, 2, '.', '');

        $order = Order::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $customer->id,
            'courier_id' => $courier?->id,
            'code' => 'T-' . Str::upper(Str::random(6)),
            'status' => $status,
            'subtotal' => $total,
            'delivery_fee' => '0.00',
            'total' => $total,
            'delivery_address' => 'Av. Siempre Viva 742',
            'delivery_phone' => '0991234567',
        ]);

        OrderItem::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => $product->price,
            'quantity' => $quantity,
            'line_total' => $total,
        ]);

        OrderStatusHistory::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'order_id' => $order->id,
            'from_status' => null,
            'to_status' => OrderStatus::Pendiente,
            'changed_by' => $customer->id,
        ]);

        return $order;
    }
}
