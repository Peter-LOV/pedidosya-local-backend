<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\PaymentException;
use App\Jobs\ProcessPaymentRefund;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Payments\PaymentGateway;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * "Procesamiento seguro del pago" (paso 3 del flujo del negocio).
 *
 * El cobro a la pasarela es una llamada EXTERNA y lenta: NUNCA se hace dentro
 * de una transacción que tenga filas bloqueadas (alargaría los bloqueos y la
 * latencia de todo el sistema). Por eso el flujo tiene 3 fases:
 *
 *   Fase 1 (transacción corta): bloquea el pedido, valida y registra el pago
 *            como "procesando". El índice único parcial de PostgreSQL impide
 *            un segundo pago vigente → doble clic = 409, nunca doble cobro.
 *   Fase 2 (sin transacción):  llama a la pasarela (PaymentGateway inyectada).
 *   Fase 3 (transacción corta): guarda el resultado y, si fue aprobado, mueve
 *            el pedido a "pagado" con OrderStatusService (historial + evento).
 */
class PaymentService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly OrderStateMachine $machine,
        private readonly OrderStatusService $status,
    ) {
    }

    /**
     * @param  array{card_token?:?string, reference?:?string}  $details
     * @return array{0: Payment, 1: Order}
     */
    public function pay(Order $order, User $payer, PaymentMethod $method, array $details = []): array
    {
        // ---------- Fase 1 ----------
        try {
            $payment = DB::transaction(function () use ($order, $payer, $method) {
                $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

                if ($locked->status->isPaid()) {
                    throw PaymentException::alreadyPaid();
                }

                if ($locked->status !== OrderStatus::Pendiente) {
                    throw PaymentException::notPayable($locked->status->label());
                }

                $this->machine->assertActorMay($payer, $locked, OrderStatus::Pagado);

                return Payment::create([
                    'tenant_id' => $locked->tenant_id,
                    'order_id' => $locked->id,
                    'user_id' => $payer->id,
                    'method' => $method,
                    'status' => PaymentStatus::Procesando,
                    'amount' => $locked->total,
                    'currency' => 'USD',
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw PaymentException::inProgress();
        }

        // ---------- Fase 2 ----------
        try {
            $result = $this->gateway->charge((string) $payment->amount, $payment->currency, $method, $details);
        } catch (Throwable $e) {
            $payment->update([
                'status' => PaymentStatus::Rechazado,
                'failure_reason' => 'Error técnico de la pasarela',
                'processed_at' => now(),
            ]);

            Log::error('payment.gateway_error', [
                'tenant_id' => $payment->tenant_id,
                'order_id' => $payment->order_id,
                'payment_id' => $payment->id,
                'error' => $e->getMessage(),
            ]);

            throw PaymentException::gatewayUnavailable();
        }

        // ---------- Fase 3 ----------
        if (! $result->approved) {
            $payment->update([
                'status' => PaymentStatus::Rechazado,
                'failure_reason' => $result->message,
                'meta' => $result->meta ?: null,
                'processed_at' => now(),
            ]);

            Log::info('payment.declined', [
                'tenant_id' => $payment->tenant_id,
                'order_id' => $payment->order_id,
                'payment_id' => $payment->id,
                'reason' => $result->message,
            ]);

            return [$payment->refresh(), $order->refresh()];
        }

        $payment->update([
            'status' => PaymentStatus::Aprobado,
            'provider_reference' => $result->reference,
            'meta' => $result->meta ?: null,
            'processed_at' => now(),
        ]);

        try {
            $updated = $this->status->transition($order, OrderStatus::Pagado, $payer, [
                'note' => "Pago {$method->label()} aprobado ({$result->reference})",
            ]);
        } catch (Throwable $e) {
            // El pedido cambió mientras se cobraba (p. ej. el admin lo canceló):
            // el dinero se devuelve, nunca queda cobrado un pedido no válido.
            $payment->update(['status' => PaymentStatus::ReembolsoPendiente]);
            ProcessPaymentRefund::dispatch($payment->id, $payment->tenant_id);

            throw $e;
        }

        Log::info('payment.approved', [
            'tenant_id' => $payment->tenant_id,
            'order_id' => $payment->order_id,
            'payment_id' => $payment->id,
            'method' => $method->value,
            'amount' => (string) $payment->amount,
        ]);

        return [$payment->refresh(), $updated];
    }
}
