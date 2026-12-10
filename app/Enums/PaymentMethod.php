<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Tarjeta = 'tarjeta';
    case Transferencia = 'transferencia';
    case Efectivo = 'efectivo';   // contra entrega: se registra como garantía del pedido

    public function label(): string
    {
        return match ($this) {
            self::Tarjeta => 'Tarjeta',
            self::Transferencia => 'Transferencia',
            self::Efectivo => 'Efectivo contra entrega',
        };
    }
}
