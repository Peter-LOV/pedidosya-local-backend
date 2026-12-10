<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase, CreatesTenants, CreatesOrders;

    private Tenant $a;
    private User $clienteA;
    private User $clienteA2;
    private User $cocinaA;
    private User $adminA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useTestJwtSecret();
        Storage::fake('local');

        $this->a = $this->makeTenant('pizza-roma');
        $this->clienteA = $this->makeUser($this->a, User::ROLE_CLIENTE);
        $this->clienteA2 = $this->makeUser($this->a, User::ROLE_CLIENTE, 'cliente2@pizza-roma.test');
        $this->cocinaA = $this->makeUser($this->a, User::ROLE_COCINA);
        $this->adminA = $this->makeUser($this->a, User::ROLE_ADMIN);
    }

    private function pay(Order $order, array $body = ['method' => 'tarjeta', 'card_token' => 'tok_visa'], ?User $as = null)
    {
        return $this->actingWithToken($as ?? $this->clienteA)
            ->postJson("/api/v1/orders/{$order->id}/pay", $body);
    }

    public function test_pago_aprobado_mueve_el_pedido_a_pagado_y_genera_factura_y_notificacion(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA); // total 10.00

        $this->pay($order)
            ->assertOk()
            ->assertJsonPath('payment.status', 'aprobado')
            ->assertJsonPath('payment.amount', '10.00')
            ->assertJsonPath('payment.last4', '4242')
            ->assertJsonPath('data.status', 'pagado')
            ->assertJsonPath('data.paid', true);

        $fresh = Order::withoutGlobalScopes()->findOrFail($order->id);
        $this->assertSame(OrderStatus::Pagado, $fresh->status);
        $this->assertNotNull($fresh->paid_at);

        // Job de factura (cola sync en pruebas)
        $this->assertNotNull($fresh->invoice_path);
        Storage::disk('local')->assertExists($fresh->invoice_path);

        // Notificación en la app para el cliente (listener en cola)
        $this->actingWithToken($this->clienteA)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('data.0.data.to', 'pagado');

        // La factura se descarga
        $this->actingWithToken($this->clienteA)
            ->get("/api/v1/orders/{$order->id}/invoice")
            ->assertOk();
    }

    public function test_pago_rechazado_responde_402_y_se_puede_reintentar(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA);

        $this->pay($order, ['method' => 'tarjeta', 'card_token' => 'tok_rechazada'])
            ->assertStatus(402)
            ->assertJsonPath('payment.status', 'rechazado');

        $this->assertSame('pendiente', Order::withoutGlobalScopes()->find($order->id)->status->value);

        // Los rechazados no bloquean un nuevo intento (índice único PARCIAL)
        $this->pay($order)->assertOk()->assertJsonPath('data.status', 'pagado');

        $this->actingWithToken($this->clienteA)
            ->getJson("/api/v1/orders/{$order->id}/payments")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.status', 'rechazado')
            ->assertJsonPath('data.1.status', 'aprobado');
    }

    public function test_no_se_puede_pagar_dos_veces(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA);

        $this->pay($order)->assertOk();
        $this->pay($order)->assertStatus(409);

        $this->assertSame(1, Payment::withoutGlobalScopes()->where('order_id', $order->id)->count());
    }

    public function test_un_pago_en_proceso_bloquea_otro_cobro_por_indice_unico_parcial(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA);

        // Simula otra petición que está cobrando en este momento (doble clic)
        Payment::withoutGlobalScopes()->create([
            'tenant_id' => $this->a->id,
            'order_id' => $order->id,
            'user_id' => $this->clienteA->id,
            'method' => 'tarjeta',
            'status' => PaymentStatus::Procesando,
            'amount' => $order->total,
        ]);

        $this->pay($order)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Ya hay un pago en proceso para este pedido. Espera unos segundos.');
    }

    public function test_falla_de_la_pasarela_responde_503_sin_cambiar_el_pedido(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA);

        $this->pay($order, ['method' => 'tarjeta', 'card_token' => 'tok_error'])->assertStatus(503);

        $this->assertSame('pendiente', Order::withoutGlobalScopes()->find($order->id)->status->value);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'status' => 'rechazado']);
    }

    public function test_validaciones_y_permisos_del_pago(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA);

        // Tarjeta sin token
        $this->pay($order, ['method' => 'tarjeta'])->assertStatus(422)->assertJsonValidationErrors('card_token');
        $this->pay($order, ['method' => 'bitcoin'])->assertStatus(422)->assertJsonValidationErrors('method');

        // Pedido de otro cliente: no existe para él
        $this->pay($order, ['method' => 'efectivo'], $this->clienteA2)->assertStatus(404);

        // La cocina no cobra
        $this->pay($order, ['method' => 'efectivo'], $this->cocinaA)->assertStatus(403);

        // El admin sí puede registrar un pago en caja
        $this->pay($order, ['method' => 'efectivo'], $this->adminA)
            ->assertOk()
            ->assertJsonPath('payment.method', 'efectivo')
            ->assertJsonPath('data.status', 'pagado');
    }

    public function test_un_pedido_cancelado_no_se_puede_pagar(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Cancelado);

        $this->pay($order)->assertStatus(422);
    }

    public function test_cancelar_un_pedido_pagado_reembolsa_y_repone_stock(): void
    {
        $product = $this->makeProduct($this->a, 'Margarita', '8.50', 3);
        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pendiente, null, $product, 2);

        $this->pay($order)->assertOk();

        // El cliente aún puede cancelar mientras la cocina no confirme
        $this->actingWithToken($this->clienteA)
            ->patchJson("/api/v1/orders/{$order->id}/cancel", ['reason' => 'Cambié de opinión'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelado');

        // ProcessPaymentRefund (cola sync en pruebas) completó el reembolso
        $payment = Payment::withoutGlobalScopes()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame(PaymentStatus::Reembolsado, $payment->status);
        $this->assertNotNull($payment->refunded_at);
        $this->assertArrayHasKey('refund_reference', $payment->meta);

        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 5]);
    }

    public function test_la_factura_solo_existe_para_pedidos_pagados(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA);

        $this->actingWithToken($this->clienteA)
            ->getJson("/api/v1/orders/{$order->id}/invoice")
            ->assertStatus(409);
    }
}
