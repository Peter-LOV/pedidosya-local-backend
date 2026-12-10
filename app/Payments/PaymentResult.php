<?php

namespace App\Payments;

/**
 * Respuesta inmutable de la pasarela.
 */
final class PaymentResult
{
    private function __construct(
        public readonly bool $approved,
        public readonly ?string $reference,
        public readonly ?string $message,
        public readonly array $meta = [],
    ) {
    }

    public static function approved(string $reference, array $meta = []): self
    {
        return new self(true, $reference, null, $meta);
    }

    public static function declined(string $message, array $meta = []): self
    {
        return new self(false, null, $message, $meta);
    }
}
