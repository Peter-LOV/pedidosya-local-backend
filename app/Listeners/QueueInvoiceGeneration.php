<?php

namespace App\Listeners;

use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Jobs\GenerateOrderInvoice;

/**
 * Cuando un pedido queda pagado, encola la generación de su factura.
 * El listener es síncrono y trivial; el trabajo pesado (PDF) va al worker.
 */
class QueueInvoiceGeneration
{
    public function handle(OrderStatusChanged $event): void
    {
        if ($event->to === OrderStatus::Pagado->value) {
            GenerateOrderInvoice::dispatch($event->orderId, $event->tenantId);
        }
    }
}
