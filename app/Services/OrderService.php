<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Address;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * OrderService (capa de servicio: Controller → Service → Model)
 *
 * Crea pedidos de forma atómica:
 *  1. bloquea los productos (lockForUpdate) para evitar sobreventa,
 *  2. valida disponibilidad y stock,
 *  3. calcula totales en centavos (sin errores de coma flotante),
 *  4. guarda pedido + ítems (snapshot de nombre y precio) + historial,
 *  5. descuenta el stock de los productos que lo controlan.
 * Si algo falla, todo se revierte (ROLLBACK de PostgreSQL).
 *
 * El pedido nace "pendiente" (de pago). El cobro lo hace PaymentService.
 */
class OrderService
{
    /**
     * @param  array{address_id:int, notes?:?string, items:array<int,array{product_id:int,quantity:int,notes?:?string}>}  $data
     */
    public function create(User $customer, array $data): Order
    {
        $tenant = Tenancy::current();

        if (! $tenant->isOpen()) {
            throw ValidationException::withMessages([
                'tenant' => 'El negocio está cerrado en este momento y no recibe pedidos.',
            ]);
        }

        $order = DB::transaction(function () use ($customer, $data, $tenant) {
            $address = Address::query()
                ->where('user_id', $customer->id)
                ->findOrFail($data['address_id']);

            $lines = collect($data['items'])->values();

            $products = Product::query()
                ->whereIn('id', $lines->pluck('product_id'))
                ->active()
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $this->assertAvailable($lines->all(), $products);

            // ---- Totales en centavos ----
            $subtotalCents = 0;
            $prepared = [];

            foreach ($lines as $line) {
                $product = $products->get($line['product_id']);
                $unitCents = $this->toCents($product->price);
                $lineCents = $unitCents * (int) $line['quantity'];
                $subtotalCents += $lineCents;

                $prepared[] = [$product, $line, $unitCents, $lineCents];
            }

            // Costo de envío del negocio (settings JSONB) o el global de config/orders.php
            $feeCents = $this->toCents($tenant->deliveryFee());

            $order = Order::create([
                'tenant_id' => $customer->tenant_id,
                'user_id' => $customer->id,
                'address_id' => $address->id,
                'code' => $this->generateCode(),
                'status' => OrderStatus::Pendiente,
                'subtotal' => $this->fromCents($subtotalCents),
                'delivery_fee' => $this->fromCents($feeCents),
                'total' => $this->fromCents($subtotalCents + $feeCents),
                'delivery_address' => $this->formatAddress($address),
                'delivery_phone' => $address->phone,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($prepared as [$product, $line, $unitCents, $lineCents]) {
                $order->items()->create([
                    'tenant_id' => $customer->tenant_id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price' => $this->fromCents($unitCents),
                    'quantity' => (int) $line['quantity'],
                    'line_total' => $this->fromCents($lineCents),
                    'notes' => $line['notes'] ?? null,
                ]);

                if ($product->stock !== null) {
                    $product->decrement('stock', (int) $line['quantity']);
                }
            }

            OrderStatusHistory::create([
                'tenant_id' => $customer->tenant_id,
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => OrderStatus::Pendiente,
                'changed_by' => $customer->id,
                'note' => null,
            ]);

            return $order;
        });

        DashboardService::flush($order->tenant_id);

        Log::info('order.created', [
            'tenant_id' => $order->tenant_id,
            'order_id' => $order->id,
            'code' => $order->code,
            'customer_id' => $customer->id,
            'total' => $order->total,
        ]);

        return $order->load(['customer:id,name,email', 'items', 'histories.user:id,name', 'activePayment']);
    }

    /**
     * Verifica que cada producto siga disponible y tenga stock suficiente.
     * Devuelve errores por ítem (items.N.campo) para que el cliente sepa cuál falló.
     */
    private function assertAvailable(array $lines, $products): void
    {
        $errors = [];

        foreach ($lines as $index => $line) {
            $product = $products->get($line['product_id']);

            if (! $product) {
                $errors["items.$index.product_id"] = 'El producto ya no está disponible.';
                continue;
            }

            if (! $product->hasStock((int) $line['quantity'])) {
                $errors["items.$index.quantity"] = "Stock insuficiente para «{$product->name}».";
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function formatAddress(Address $address): string
    {
        return $address->reference
            ? "{$address->address_line} — {$address->reference}"
            : $address->address_line;
    }

    private function generateCode(): string
    {
        do {
            $code = 'PD-' . Str::upper(Str::random(6));
        } while (Order::query()->where('code', $code)->exists());

        return $code;
    }

    private function toCents(string|int|float $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
