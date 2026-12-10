<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Errores de negocio del cobro. Se renderizan solos con el código HTTP adecuado.
 */
class PaymentException extends RuntimeException
{
    public function __construct(string $message, private readonly int $status)
    {
        parent::__construct($message);
    }

    /** 409: el pedido ya tiene un pago aprobado */
    public static function alreadyPaid(): self
    {
        return new self('Este pedido ya fue pagado.', 409);
    }

    /** 409: hay otro intento de pago en curso (doble clic / dos pestañas) */
    public static function inProgress(): self
    {
        return new self('Ya hay un pago en proceso para este pedido. Espera unos segundos.', 409);
    }

    /** 422: el pedido no está en un estado que se pueda pagar */
    public static function notPayable(string $statusLabel): self
    {
        return new self("No se puede pagar un pedido en estado «{$statusLabel}».", 422);
    }

    /** 503: la pasarela falló (no es culpa del cliente; puede reintentar) */
    public static function gatewayUnavailable(): self
    {
        return new self('La pasarela de pagos no está disponible. Intenta nuevamente.', 503);
    }

    public function status(): int
    {
        return $this->status;
    }

    /** Errores esperados del negocio: no se registran como fallas, salvo el 503. */
    public function report(): bool
    {
        return $this->status !== 503;
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], $this->status);
    }
}
