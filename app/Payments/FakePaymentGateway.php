<?php

namespace App\Payments;

use App\Enums\PaymentMethod;
use Illuminate\Support\Str;

/**
 * Pasarela simulada para el caso práctico (no mueve dinero real).
 *
 * Reglas para probar los dos caminos del flujo:
 *   - tarjeta con card_token "tok_rechazada"   → rechazada (fondos insuficientes)
 *   - tarjeta con card_token "tok_error"       → falla técnica (excepción)
 *   - cualquier otro token / transferencia / efectivo → aprobado
 *
 * Nunca recibe ni guarda números de tarjeta: solo un token (como Stripe/Kushki).
 */
class FakePaymentGateway implements PaymentGateway
{
    public function charge(string $amount, string $currency, PaymentMethod $method, array $details = []): PaymentResult
    {
        $token = $details['card_token'] ?? null;

        if ($method === PaymentMethod::Tarjeta) {
            if ($token === 'tok_error') {
                throw new \RuntimeException('La pasarela de pagos no respondió.');
            }

            if ($token === 'tok_rechazada') {
                return PaymentResult::declined('Tarjeta rechazada: fondos insuficientes.', ['last4' => '0002']);
            }
        }

        $prefix = match ($method) {
            PaymentMethod::Tarjeta => 'ch_',
            PaymentMethod::Transferencia => 'tr_',
            PaymentMethod::Efectivo => 'cash_',
        };

        return PaymentResult::approved($prefix . Str::lower(Str::random(16)), array_filter([
            'last4' => $method === PaymentMethod::Tarjeta ? '4242' : null,
            'reference' => $details['reference'] ?? null,
        ]));
    }

    public function refund(string $providerReference, string $amount, string $currency): PaymentResult
    {
        return PaymentResult::approved('re_' . Str::lower(Str::random(16)), ['charge' => $providerReference]);
    }
}
