<?php

namespace App\Enums;

/**
 * Estados del pedido (máquina de estados del caso práctico).
 *
 *   pendiente → pagado → confirmado → en_preparacion → listo → en_camino → entregado
 *       └──────────────── cancelado (desde cualquier estado previo a entregado) ───────┘
 *
 * Equivalencia con el diagrama de clase:
 *   Pendiente  = solicitud recibida            Procesando = confirmado / en_preparacion / listo
 *   Pagado     = transacción validada          Enviado    = en_camino (→ entregado)
 *   Cancelado  = anulación controlada (repone stock y reembolsa el pago)
 *
 * Las reglas de transición viven en App\Services\OrderStateMachine.
 */
enum OrderStatus: string
{
    case Pendiente = 'pendiente';
    case Pagado = 'pagado';
    case Confirmado = 'confirmado';
    case EnPreparacion = 'en_preparacion';
    case Listo = 'listo';
    case EnCamino = 'en_camino';
    case Entregado = 'entregado';
    case Cancelado = 'cancelado';

    public function label(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente de pago',
            self::Pagado => 'Pagado',
            self::Confirmado => 'Confirmado',
            self::EnPreparacion => 'En preparación',
            self::Listo => 'Listo',
            self::EnCamino => 'En camino',
            self::Entregado => 'Entregado',
            self::Cancelado => 'Cancelado',
        };
    }

    /** Estados terminales: el pedido ya no puede cambiar. */
    public function isFinal(): bool
    {
        return $this === self::Entregado || $this === self::Cancelado;
    }

    /** ¿El cliente ya pagó? (estados posteriores al pago, excepto cancelado) */
    public function isPaid(): bool
    {
        return ! in_array($this, [self::Pendiente, self::Cancelado], true);
    }

    /** @return string[] */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
