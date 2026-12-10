<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Jobs\GenerateOrderInvoice;
use App\Jobs\ProcessPaymentRefund;
use App\Listeners\SendOrderStatusNotification;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\OrderStatusUpdated;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

/**
 * Trabajo en segundo plano: la petición HTTP solo ENCOLA; el worker hace lo lento.
 */
class QueueNotificationsTest extends TestCase
{
    use RefreshDatabase, CreatesTenants, CreatesOrders;

    private Tenant $a;
    private User $clienteA;
    private User $cocinaA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useTestJwtSecret();
        Storage::fake('local');

        $this->a = $this->makeTenant('pizza-roma');
        $this->clienteA = $this->makeUser($this->a, User::ROLE_CLIENTE);
        $this->cocinaA = $this->makeUser($this->a, User::ROLE_COCINA);
    }

    public function test_el_pago_encola_notificacion_y_factura_en_sus_colas(): void
    {
        Queue::fake();

        $order = $this->makeOrder($this->a, $this->clienteA);

        $this->actingWithToken($this->clienteA)
            ->postJson("/api/v1/orders/{$order->id}/pay", ['method' => 'efectivo'])
            ->assertOk();

        Queue::assertPushedOn('invoices', GenerateOrderInvoice::class,
            fn (GenerateOrderInvoice $job) => $job->orderId === $order->id && $job->tenantId === $this->a->id);

        Queue::assertPushedOn('notifications', CallQueuedListener::class,
            fn (CallQueuedListener $job) => $job->class === SendOrderStatusNotification::class);
    }

    public function test_cancelar_un_pedido_pagado_encola_el_reembolso(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA);

        $this->actingWithToken($this->clienteA)
            ->postJson("/api/v1/orders/{$order->id}/pay", ['method' => 'tarjeta', 'card_token' => 'tok_visa'])
            ->assertOk();

        Queue::fake();

        $this->actingWithToken($this->cocinaA)
            ->patchJson("/api/v1/orders/{$order->id}/cancel", ['reason' => 'Sin ingredientes'])
            ->assertOk();

        Queue::assertPushedOn('payments', ProcessPaymentRefund::class);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'status' => 'reembolso_pendiente']);
    }

    public function test_el_worker_notifica_al_cliente_por_correo_y_en_la_app(): void
    {
        Notification::fake();

        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pagado);

        $this->actingWithToken($this->cocinaA)
            ->patchJson("/api/v1/orders/{$order->id}/confirm")
            ->assertOk();

        Notification::assertSentTo(
            $this->clienteA,
            OrderStatusUpdated::class,
            fn (OrderStatusUpdated $n, array $channels) => $n->to === 'confirmado'
                && $n->code === $order->code
                && in_array('mail', $channels, true)
                && in_array('database', $channels, true)
        );
    }

    public function test_el_cliente_lee_y_marca_sus_notificaciones(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pagado);

        $this->actingWithToken($this->cocinaA)->patchJson("/api/v1/orders/{$order->id}/confirm")->assertOk();
        $this->actingWithToken($this->cocinaA)->patchJson("/api/v1/orders/{$order->id}/preparing")->assertOk();

        $response = $this->actingWithToken($this->clienteA)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 2)
            ->assertJsonPath('data.0.data.code', $order->code);

        $id = $response->json('data.0.id');

        $this->actingWithToken($this->clienteA)->patchJson("/api/v1/notifications/{$id}/read")->assertOk();
        $this->actingWithToken($this->clienteA)->getJson('/api/v1/notifications')->assertJsonPath('unread_count', 1);

        // Un id que no es UUID no llega a PostgreSQL (404 de la ruta, no error 500)
        $this->actingWithToken($this->clienteA)->patchJson('/api/v1/notifications/123/read')->assertStatus(404);

        // La cocina no ve las notificaciones del cliente
        $this->actingWithToken($this->cocinaA)->patchJson("/api/v1/notifications/{$id}/read")->assertStatus(404);
    }

    public function test_orders_expire_unpaid_cancela_los_pedidos_sin_pago(): void
    {
        $product = $this->makeProduct($this->a, 'Margarita', '8.50', 3);
        $viejo = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pendiente, null, $product, 2);
        $reciente = $this->makeOrder($this->a, $this->clienteA);
        $pagado = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pagado);

        DB::table('orders')->whereIn('id', [$viejo->id, $pagado->id])->update(['created_at' => now()->subHour()]);

        $this->artisan('orders:expire-unpaid', ['--minutes' => 30])
            ->expectsOutputToContain('Pedidos cancelados por falta de pago: 1')
            ->assertSuccessful();

        $this->assertSame('cancelado', Order::withoutGlobalScopes()->find($viejo->id)->status->value);
        $this->assertSame('pendiente', Order::withoutGlobalScopes()->find($reciente->id)->status->value);
        $this->assertSame('pagado', Order::withoutGlobalScopes()->find($pagado->id)->status->value);

        // El sistema queda registrado como autor (changed_by = null) y se repone el stock
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $viejo->id,
            'to_status' => 'cancelado',
            'changed_by' => null,
        ]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 5]);
    }
}
