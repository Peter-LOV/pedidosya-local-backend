<?php

namespace App\Payments;

use App\Enums\PaymentMethod;

/**
 * Contrato de la pasarela de pagos (Inversión de Dependencias).
 *
 * El resto del sistema depende de esta interfaz, no de un proveedor concreto.
 * AppServiceProvider decide qué implementación inyecta el Service Container:
 * hoy FakePaymentGateway; mañana Stripe, PayPhone, Kushki... sin tocar
 * PaymentService ni los controladores. En las pruebas se puede reemplazar
 * con $this->app->instance(PaymentGateway::class, $mock).
 */
interface PaymentGateway
{
    /**
     * Cobra $amount (string con 2 decimales). Nunca lanza por un rechazo:
     * devuelve PaymentResult::declined(). Solo lanza ante fallas técnicas.
     *
     * @param  array{card_token?:?string, reference?:?string}  $details
     */
    public function charge(string $amount, string $currency, PaymentMethod $method, array $details = []): PaymentResult;

    /** Devuelve al cliente un cobro aprobado. */
    public function refund(string $providerReference, string $amount, string $currency): PaymentResult;
}
