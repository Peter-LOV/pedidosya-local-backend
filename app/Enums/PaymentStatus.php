<?php

namespace App\Enums;

/**
 * Ciclo de vida de un pago.
 *
 *   procesando → aprobado → (reembolso_pendiente → reembolsado)
 *        └─────→ rechazado
 *
 * "procesando" existe para bloquear un segundo cobro mientras la pasarela
 * responde (índice único parcial payments_one_active_per_order).
 */
enum PaymentStatus: string
{
    case Procesando = 'procesando';
    case Aprobado = 'aprobado';
    case Rechazado = 'rechazado';
    case ReembolsoPendiente = 'reembolso_pendiente';
    case Reembolsado = 'reembolsado';

    public function label(): string
    {
        return match ($this) {
            self::Procesando => 'Procesando',
            self::Aprobado => 'Aprobado',
            self::Rechazado => 'Rechazado',
            self::ReembolsoPendiente => 'Reembolso en proceso',
            self::Reembolsado => 'Reembolsado',
        };
    }
}
