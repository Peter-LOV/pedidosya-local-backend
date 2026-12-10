<?php

namespace App\Jobs;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Tenant;
use App\Payments\PaymentGateway;
use App\Support\Tenancy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Reembolso de un pago cuando el pedido se cancela ("anulación controlada").
 *
 * Va en cola porque depende de un servicio externo: la cancelación responde al
 * instante y el reembolso se reintenta solo (3 intentos, espera creciente) si
 * la pasarela falla.
 *
 * Recibe ids (no modelos): en el worker no hay contexto de tenant y el
 * TenantScope impediría rehidratar un modelo serializado.
 */
class ProcessPaymentRefund implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Segundos de espera entre reintentos */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public int $paymentId,
        public int $tenantId,
    ) {
        $this->onQueue('payments');
    }

    public function handle(PaymentGateway $gateway): void
    {
        $tenant = Tenant::query()->findOrFail($this->tenantId);

        Tenancy::run($tenant, function () use ($gateway) {
            $payment = Payment::query()->find($this->paymentId);

            // Idempotente: si ya se reembolsó (reintento) no se cobra dos veces
            if (! $payment || $payment->status !== PaymentStatus::ReembolsoPendiente) {
                return;
            }

            $result = $gateway->refund((string) $payment->provider_reference, (string) $payment->amount, $payment->currency);

            if (! $result->approved) {
                throw new \RuntimeException("Reembolso rechazado por la pasarela: {$result->message}");
            }

            $payment->update([
                'status' => PaymentStatus::Reembolsado,
                'refunded_at' => now(),
                'meta' => array_merge($payment->meta ?? [], ['refund_reference' => $result->reference]),
            ]);

            Log::info('payment.refunded', [
                'tenant_id' => $payment->tenant_id,
                'order_id' => $payment->order_id,
                'payment_id' => $payment->id,
                'refund_reference' => $result->reference,
            ]);
        });
    }

    public function failed(\Throwable $e): void
    {
        Log::critical('payment.refund_failed', [
            'tenant_id' => $this->tenantId,
            'payment_id' => $this->paymentId,
            'error' => $e->getMessage(),
        ]);
    }
}
