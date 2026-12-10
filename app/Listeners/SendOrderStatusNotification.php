<?php

namespace App\Listeners;

use App\Events\OrderStatusChanged;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\OrderStatusUpdated;
use App\Support\Tenancy;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * "Notificación asíncrona al cliente" (RF-06.2).
 *
 * Es un listener EN COLA: la petición que cambió el estado responde de
 * inmediato y el worker envía el correo y guarda la notificación en la app.
 * $afterCommit garantiza que solo se encola si la transacción hizo COMMIT.
 */
class SendOrderStatusNotification implements ShouldQueue
{
    public string $queue = 'notifications';

    public bool $afterCommit = true;

    public int $tries = 3;

    public function handle(OrderStatusChanged $event): void
    {
        $tenant = Tenant::query()->find($event->tenantId);

        if (! $tenant) {
            return;
        }

        Tenancy::run($tenant, function () use ($event) {
            $customer = User::query()->find($event->customerId);
            $order = Order::query()->find($event->orderId);

            if (! $customer || ! $order) {
                return;
            }

            // notifyNow: ya estamos en el worker; no hace falta volver a encolar
            $customer->notifyNow(new OrderStatusUpdated(
                orderId: $order->id,
                code: $order->code,
                from: $event->from,
                to: $event->to,
                total: (string) $order->total,
                cancelReason: $order->cancel_reason,
            ));
        });
    }
}
