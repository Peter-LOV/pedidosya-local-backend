<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Se dispara DESPUÉS de confirmar la transacción cuando cambia el estado de un pedido (RF-06.1).
 *
 * Solo lleva datos primitivos (ids y strings), nunca modelos Eloquent:
 * en el Sprint 6 los listeners correrán en colas, donde no existe contexto de
 * tenant, y rehidratar un modelo con TenantScope fallaría. Con ids, el job
 * restablece el tenant (Tenancy::set) antes de consultar.
 */
class OrderStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly int $orderId,
        public readonly int $tenantId,
        public readonly string $code,
        public readonly ?string $from,
        public readonly string $to,
        public readonly ?int $actorId,
        public readonly int $customerId,
    ) {
    }
}
