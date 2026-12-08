<?php

namespace App\Enums;

/**
 * Estados del pedido.
 *
 * pendiente → confirmado → en_preparacion → listo → en_camino → entregado
 *      └──────────────── cancelado (antes de entregado) ────────────────┘
 *
 * Las reglas de transición viven en App\Services\OrderStateMachine (Sprint 5).
 */
enum OrderStatus: string
{
    case Pendiente = 'pendiente';
    case Confirmado = 'confirmado';
    case EnPreparacion = 'en_preparacion';
    case Listo = 'listo';
    case EnCamino = 'en_camino';
    case Entregado = 'entregado';
    case Cancelado = 'cancelado';

    public function label(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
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

    /** @return string[] */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
