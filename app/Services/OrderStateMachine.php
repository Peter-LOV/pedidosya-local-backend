<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Exceptions\InvalidOrderTransitionException;
use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Máquina de estados del pedido. No toca la base de datos: solo decide.
 *
 *   pendiente → confirmado → en_preparacion → listo → en_camino → entregado
 *       └───────────── cancelado (desde cualquier estado previo a entregado)
 *
 * Quién puede mover el pedido (RF-04.5):
 *
 *   hacia                          admin   cocina                         repartidor           cliente
 *   confirmado/en_preparacion/listo  ✔      ✔                              ✘                    ✘
 *   en_camino                        ✔      ✘                              ✔ (se autoasigna)    ✘
 *   entregado                        ✔      ✘                              ✔ (solo el suyo)     ✘
 *   cancelado                        ✔      ✔ hasta en_preparacion         ✘                    ✔ solo el suyo y solo si está pendiente
 */
class OrderStateMachine
{
    /**
     * Estados a los que se puede llegar desde $from (según el flujo, sin considerar roles).
     *
     * @return OrderStatus[]
     */
    public function allowedTargets(OrderStatus $from): array
    {
        return match ($from) {
            OrderStatus::Pendiente => [OrderStatus::Confirmado, OrderStatus::Cancelado],
            OrderStatus::Confirmado => [OrderStatus::EnPreparacion, OrderStatus::Cancelado],
            OrderStatus::EnPreparacion => [OrderStatus::Listo, OrderStatus::Cancelado],
            OrderStatus::Listo => [OrderStatus::EnCamino, OrderStatus::Cancelado],
            OrderStatus::EnCamino => [OrderStatus::Entregado, OrderStatus::Cancelado],
            OrderStatus::Entregado, OrderStatus::Cancelado => [],
        };
    }

    public function canTransition(OrderStatus $from, OrderStatus $to): bool
    {
        return in_array($to, $this->allowedTargets($from), true);
    }

    /**
     * @throws InvalidOrderTransitionException  (HTTP 422)
     */
    public function assertCanTransition(OrderStatus $from, OrderStatus $to): void
    {
        if (! $this->canTransition($from, $to)) {
            throw new InvalidOrderTransitionException($from, $to);
        }
    }

    /**
     * ¿Puede este usuario llevar este pedido al estado $to?
     * Se evalúa con el estado ACTUAL del pedido.
     */
    public function actorMay(User $actor, Order $order, OrderStatus $to): bool
    {
        if ($actor->isAdmin()) {
            return true;
        }

        return match ($to) {
            OrderStatus::Confirmado,
            OrderStatus::EnPreparacion,
            OrderStatus::Listo => $actor->hasRole(User::ROLE_COCINA),

            OrderStatus::EnCamino => $actor->hasRole(User::ROLE_REPARTIDOR),

            OrderStatus::Entregado => $actor->hasRole(User::ROLE_REPARTIDOR)
                && (int) $order->courier_id === (int) $actor->id,

            OrderStatus::Cancelado => $this->mayCancel($actor, $order),

            default => false,
        };
    }

    /**
     * @throws AuthorizationException  (HTTP 403)
     */
    public function assertActorMay(User $actor, Order $order, OrderStatus $to): void
    {
        if (! $this->actorMay($actor, $order, $to)) {
            throw new AuthorizationException(
                "Tu rol no puede cambiar este pedido a «{$to->label()}» en su estado actual."
            );
        }
    }

    /**
     * Transiciones que el usuario puede ejecutar ahora mismo sobre el pedido
     * (útil para que el front muestre solo los botones válidos).
     *
     * @return OrderStatus[]
     */
    public function availableTransitions(User $actor, Order $order): array
    {
        return array_values(array_filter(
            $this->allowedTargets($order->status),
            fn (OrderStatus $to) => $this->actorMay($actor, $order, $to)
        ));
    }

    private function mayCancel(User $actor, Order $order): bool
    {
        $from = $order->status;

        if ($actor->hasRole(User::ROLE_COCINA)) {
            return in_array(
                $from,
                [OrderStatus::Pendiente, OrderStatus::Confirmado, OrderStatus::EnPreparacion],
                true
            );
        }

        if ($actor->hasRole(User::ROLE_CLIENTE)) {
            return (int) $order->user_id === (int) $actor->id && $from === OrderStatus::Pendiente;
        }

        return false;
    }
}
