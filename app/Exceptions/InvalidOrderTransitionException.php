<?php

namespace App\Exceptions;

use App\Enums\OrderStatus;
use App\Services\OrderStateMachine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Transición de estado no permitida por el flujo del pedido (HTTP 422).
 * Se renderiza a sí misma, por eso no requiere cambios en bootstrap/app.php.
 */
class InvalidOrderTransitionException extends RuntimeException
{
    public function __construct(
        public readonly OrderStatus $from,
        public readonly OrderStatus $to,
    ) {
        parent::__construct(
            "No se puede pasar el pedido de «{$from->label()}» a «{$to->label()}»."
        );
    }

    /**
     * Es un error de negocio esperado (422), no una falla del sistema:
     * se devuelve algo distinto de false para que Laravel NO lo registre como error.
     * El cambio válido ya queda auditado con el log 'order.status_changed'.
     */
    public function report(): bool
    {
        return true;
    }

    public function render(Request $request): JsonResponse
    {
        $allowed = array_map(
            fn (OrderStatus $s) => $s->value,
            app(OrderStateMachine::class)->allowedTargets($this->from)
        );

        return response()->json([
            'message' => $this->getMessage(),
            'from' => $this->from->value,
            'to' => $this->to->value,
            'allowed' => $allowed,
        ], 422);
    }
}
