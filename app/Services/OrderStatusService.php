<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Ejecuta cambios de estado de forma segura:
 *  1. bloquea la fila del pedido (lockForUpdate) → dos peticiones simultáneas no pueden
 *     aplicar la misma transición dos veces,
 *  2. valida el flujo (422) y el rol (403) con OrderStateMachine,
 *  3. actualiza estado, marca de tiempo y repartidor,
 *  4. registra el historial (quién, cuándo, de qué a qué),
 *  5. si se cancela, repone el stock,
 *  6. dispara OrderStatusChanged al confirmar la transacción.
 */
class OrderStatusService
{
    public function __construct(private readonly OrderStateMachine $machine)
    {
    }

    /**
     * @param  array{note?:?string, reason?:?string, courier_id?:?int}  $context
     */
    public function transition(Order $order, OrderStatus $to, User $actor, array $context = []): Order
    {
        [$locked, $from] = DB::transaction(function () use ($order, $to, $actor, $context) {
            // Se relee con bloqueo: el estado que importa es el real, no el de la petición
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $from = $locked->status;

            $this->machine->assertCanTransition($from, $to);
            $this->machine->assertActorMay($actor, $locked, $to);

            $attributes = ['status' => $to];

            if ($column = $this->timestampColumn($to)) {
                $attributes[$column] = now();
            }

            if ($to === OrderStatus::EnCamino) {
                $courierId = $actor->hasRole(User::ROLE_REPARTIDOR)
                    ? $actor->id
                    : ($context['courier_id'] ?? null);

                if ($courierId) {
                    $attributes['courier_id'] = $courierId;
                }
            }

            if ($to === OrderStatus::Cancelado) {
                $attributes['cancel_reason'] = $context['reason'] ?? null;
                $this->restoreStock($locked);
            }

            $locked->forceFill($attributes)->save();

            OrderStatusHistory::create([
                'tenant_id' => $locked->tenant_id,
                'order_id' => $locked->id,
                'from_status' => $from,
                'to_status' => $to,
                'changed_by' => $actor->id,
                'note' => $context['reason'] ?? $context['note'] ?? null,
            ]);

            Log::info('order.status_changed', [
                'tenant_id' => $locked->tenant_id,
                'order_id' => $locked->id,
                'code' => $locked->code,
                'from' => $from->value,
                'to' => $to->value,
                'actor_id' => $actor->id,
                'actor_role' => $actor->role,
            ]);

            return [$locked, $from];
        });

        // Fuera de la transacción: si algo falló arriba, el evento nunca se emite
        event(new OrderStatusChanged(
            orderId: $locked->id,
            tenantId: $locked->tenant_id,
            code: $locked->code,
            from: $from->value,
            to: $to->value,
            actorId: $actor->id,
            customerId: $locked->user_id,
        ));

        return $locked->load(['customer:id,name,email', 'items', 'histories.user:id,name']);
    }

    private function timestampColumn(OrderStatus $status): ?string
    {
        return match ($status) {
            OrderStatus::Confirmado => 'confirmed_at',
            OrderStatus::EnPreparacion => 'preparing_at',
            OrderStatus::Listo => 'ready_at',
            OrderStatus::EnCamino => 'on_the_way_at',
            OrderStatus::Entregado => 'delivered_at',
            OrderStatus::Cancelado => 'cancelled_at',
            default => null,
        };
    }

    /**
     * Devuelve al inventario lo que el pedido había descontado
     * (solo productos que controlan stock; incluye productos eliminados después).
     */
    private function restoreStock(Order $order): void
    {
        foreach ($order->items as $item) {
            if ($item->product_id) {
                Product::withTrashed()
                    ->whereKey($item->product_id)
                    ->whereNotNull('stock')
                    ->increment('stock', $item->quantity);
            }
        }
    }
}
