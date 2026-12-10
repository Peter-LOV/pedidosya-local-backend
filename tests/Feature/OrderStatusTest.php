<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class OrderStatusTest extends TestCase
{
    use RefreshDatabase, CreatesTenants, CreatesOrders;

    private Tenant $a;
    private Tenant $b;
    private User $adminA;
    private User $clienteA;
    private User $clienteA2;
    private User $cocinaA;
    private User $repartidorA;
    private User $repartidorA2;
    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useTestJwtSecret();

        $this->a = $this->makeTenant('pizza-roma');
        $this->b = $this->makeTenant('burger-house');

        $this->adminA = $this->makeUser($this->a, User::ROLE_ADMIN);
        $this->clienteA = $this->makeUser($this->a, User::ROLE_CLIENTE);
        $this->clienteA2 = $this->makeUser($this->a, User::ROLE_CLIENTE, 'cliente2@pizza-roma.test');
        $this->cocinaA = $this->makeUser($this->a, User::ROLE_COCINA);
        $this->repartidorA = $this->makeUser($this->a, User::ROLE_REPARTIDOR);
        $this->repartidorA2 = $this->makeUser($this->a, User::ROLE_REPARTIDOR, 'repartidor2@pizza-roma.test');

        $this->adminB = $this->makeUser($this->b, User::ROLE_ADMIN);
    }

    private function url(Order $order, string $action): string
    {
        return "/api/v1/orders/{$order->id}/{$action}";
    }

    private function statusOf(Order $order): string
    {
        return Order::withoutGlobalScopes()->findOrFail($order->id)->status->value;
    }

    /* ======================= Flujo feliz ======================= */

    public function test_flujo_completo_de_pendiente_a_entregado(): void
    {
        Storage::fake('local');
        $order = $this->makeOrder($this->a, $this->clienteA);

        // El cliente paga: pendiente → pagado
        $this->actingWithToken($this->clienteA)
            ->postJson($this->url($order, 'pay'), ['method' => 'tarjeta', 'card_token' => 'tok_visa'])
            ->assertOk()->assertJsonPath('data.status', 'pagado');

        $this->actingWithToken($this->cocinaA)
            ->patchJson($this->url($order, 'confirm'))
            ->assertOk()->assertJsonPath('data.status', 'confirmado');

        $this->actingWithToken($this->cocinaA)
            ->patchJson($this->url($order, 'preparing'))
            ->assertOk()->assertJsonPath('data.status', 'en_preparacion');

        $this->actingWithToken($this->cocinaA)
            ->patchJson($this->url($order, 'ready'))
            ->assertOk()->assertJsonPath('data.status', 'listo');

        // El repartidor toma el pedido: queda asignado a él
        $this->actingWithToken($this->repartidorA)
            ->patchJson($this->url($order, 'on-the-way'))
            ->assertOk()
            ->assertJsonPath('data.status', 'en_camino')
            ->assertJsonPath('data.courier_id', $this->repartidorA->id);

        $this->actingWithToken($this->repartidorA)
            ->patchJson($this->url($order, 'delivered'))
            ->assertOk()->assertJsonPath('data.status', 'entregado');

        // Historial automático: creación + 6 transiciones, en orden
        $trail = DB::table('order_status_histories')
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->pluck('to_status')
            ->all();

        $this->assertSame(
            ['pendiente', 'pagado', 'confirmado', 'en_preparacion', 'listo', 'en_camino', 'entregado'],
            $trail
        );

        // Marcas de tiempo
        $fresh = Order::withoutGlobalScopes()->findOrFail($order->id);
        $this->assertNotNull($fresh->paid_at);
        $this->assertNotNull($fresh->confirmed_at);
        $this->assertNotNull($fresh->preparing_at);
        $this->assertNotNull($fresh->ready_at);
        $this->assertNotNull($fresh->on_the_way_at);
        $this->assertNotNull($fresh->delivered_at);
        $this->assertNull($fresh->cancelled_at);
    }

    public function test_el_endpoint_generico_put_status_aplica_las_mismas_reglas(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pagado);

        // Cocina avanza con PUT /status
        $this->actingWithToken($this->cocinaA)
            ->putJson($this->url($order, 'status'), ['status' => 'confirmado', 'note' => 'OK'])
            ->assertOk()->assertJsonPath('data.status', 'confirmado');

        // El cliente ve su pedido pero no puede moverlo en cocina (403)
        $this->actingWithToken($this->clienteA)
            ->putJson($this->url($order, 'status'), ['status' => 'en_preparacion'])
            ->assertStatus(403);

        // Nadie, ni el admin, puede saltar estados (422)
        $this->actingWithToken($this->adminA)
            ->putJson($this->url($order, 'status'), ['status' => 'entregado'])
            ->assertStatus(422)->assertJsonPath('allowed', ['en_preparacion', 'cancelado']);

        // "pagado" solo se alcanza cobrando
        $this->actingWithToken($this->adminA)
            ->putJson($this->url($order, 'status'), ['status' => 'pagado'])
            ->assertStatus(422)->assertJsonValidationErrors('status');

        $this->assertSame('confirmado', $this->statusOf($order));
    }

    /* ======================= Flujo inválido ======================= */

    public function test_no_se_pueden_saltar_estados(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pagado);

        $this->actingWithToken($this->cocinaA)
            ->patchJson($this->url($order, 'ready'))
            ->assertStatus(422)
            ->assertJsonPath('from', 'pagado')
            ->assertJsonPath('to', 'listo')
            ->assertJsonPath('allowed', ['confirmado', 'cancelado']);

        $this->assertSame('pagado', $this->statusOf($order));
    }

    public function test_repetir_una_transicion_ya_aplicada_falla(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pagado);

        $this->actingWithToken($this->cocinaA)->patchJson($this->url($order, 'confirm'))->assertOk();
        $this->actingWithToken($this->cocinaA)->patchJson($this->url($order, 'confirm'))->assertStatus(422);
    }

    public function test_los_estados_finales_no_cambian(): void
    {
        $entregado = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Entregado, $this->repartidorA);
        $cancelado = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Cancelado);

        $this->actingWithToken($this->adminA)
            ->patchJson($this->url($entregado, 'cancel'), ['reason' => 'Error'])
            ->assertStatus(422);

        $this->actingWithToken($this->adminA)
            ->patchJson($this->url($cancelado, 'confirm'))
            ->assertStatus(422);

        $this->assertSame('entregado', $this->statusOf($entregado));
        $this->assertSame('cancelado', $this->statusOf($cancelado));
    }

    /* ======================= Roles ======================= */

    public function test_los_roles_sin_permiso_reciben_403(): void
    {
        $pagado = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pagado);
        $listo = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Listo);

        $this->actingWithToken($this->clienteA)
            ->patchJson($this->url($pagado, 'confirm'))->assertStatus(403);

        $this->actingWithToken($this->repartidorA)
            ->patchJson($this->url($pagado, 'confirm'))->assertStatus(403);

        $this->actingWithToken($this->cocinaA)
            ->patchJson($this->url($listo, 'on-the-way'))->assertStatus(403);

        $this->actingWithToken($this->cocinaA)
            ->patchJson($this->url($listo, 'delivered'))->assertStatus(403);

        $this->assertSame('pagado', $this->statusOf($pagado));
        $this->assertSame('listo', $this->statusOf($listo));
    }

    public function test_el_repartidor_solo_entrega_sus_propios_pedidos(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::EnCamino, $this->repartidorA2);

        // Para repartidorA el pedido ni siquiera existe
        $this->actingWithToken($this->repartidorA)
            ->patchJson($this->url($order, 'delivered'))
            ->assertStatus(404);

        $this->actingWithToken($this->repartidorA2)
            ->patchJson($this->url($order, 'delivered'))
            ->assertOk()
            ->assertJsonPath('data.status', 'entregado');
    }

    public function test_el_admin_puede_asignar_repartidor_al_despachar(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Listo);

        $this->actingWithToken($this->adminA)
            ->patchJson($this->url($order, 'on-the-way'), ['courier_id' => $this->repartidorA->id])
            ->assertOk()
            ->assertJsonPath('data.courier_id', $this->repartidorA->id);
    }

    public function test_el_repartidor_asignado_debe_ser_un_repartidor_del_tenant(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Listo);

        // Un cliente no es repartidor
        $this->actingWithToken($this->adminA)
            ->patchJson($this->url($order, 'on-the-way'), ['courier_id' => $this->clienteA->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('courier_id');

        // Un repartidor de otro tenant tampoco
        $ajeno = $this->makeUser($this->b, User::ROLE_REPARTIDOR);
        $this->actingWithToken($this->adminA)
            ->patchJson($this->url($order, 'on-the-way'), ['courier_id' => $ajeno->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('courier_id');
    }

    /* ======================= Cancelaciones ======================= */

    public function test_el_cliente_cancela_su_pedido_pendiente_y_se_repone_el_stock(): void
    {
        $product = $this->makeProduct($this->a, 'Margarita', '8.50', 3); // ya descontado: quedaban 3
        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pendiente, null, $product, 2);

        $this->actingWithToken($this->clienteA)
            ->patchJson($this->url($order, 'cancel'), ['reason' => 'Me arrepentí'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelado')
            ->assertJsonPath('data.cancel_reason', 'Me arrepentí');

        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 5]);
        $this->assertNotNull(Order::withoutGlobalScopes()->find($order->id)->cancelled_at);
    }

    public function test_el_cliente_puede_cancelar_sin_motivo(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA);

        $this->actingWithToken($this->clienteA)
            ->patchJson($this->url($order, 'cancel'))
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelado');
    }

    public function test_el_cliente_no_puede_cancelar_una_vez_confirmado(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Confirmado);

        $this->actingWithToken($this->clienteA)
            ->patchJson($this->url($order, 'cancel'))
            ->assertStatus(403);

        $this->assertSame('confirmado', $this->statusOf($order));
    }

    public function test_el_cliente_no_puede_cancelar_el_pedido_de_otro_cliente(): void
    {
        $ajeno = $this->makeOrder($this->a, $this->clienteA2);

        $this->actingWithToken($this->clienteA)
            ->patchJson($this->url($ajeno, 'cancel'))
            ->assertStatus(404);
    }

    public function test_la_cocina_cancela_hasta_en_preparacion(): void
    {
        $enPreparacion = $this->makeOrder($this->a, $this->clienteA, OrderStatus::EnPreparacion);
        $listo = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Listo);

        $this->actingWithToken($this->cocinaA)
            ->patchJson($this->url($enPreparacion, 'cancel'), ['reason' => 'Sin ingredientes'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelado');

        // Un pedido "listo" ya no es visible para la cocina
        $this->actingWithToken($this->cocinaA)
            ->patchJson($this->url($listo, 'cancel'), ['reason' => 'x'])
            ->assertStatus(404);
    }

    public function test_el_personal_debe_indicar_el_motivo_al_cancelar(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::EnCamino, $this->repartidorA);

        $this->actingWithToken($this->adminA)
            ->patchJson($this->url($order, 'cancel'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');

        $this->actingWithToken($this->adminA)
            ->patchJson($this->url($order, 'cancel'), ['reason' => 'Cliente no responde'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelado');

        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'to_status' => 'cancelado',
            'note' => 'Cliente no responde',
            'changed_by' => $this->adminA->id,
        ]);
    }

    /* ======================= Aislamiento ======================= */

    public function test_un_admin_de_otro_tenant_no_puede_cambiar_el_pedido(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA);

        $this->actingWithToken($this->adminB)
            ->patchJson($this->url($order, 'cancel'), ['reason' => 'x'])
            ->assertStatus(404);

        $this->actingWithToken($this->adminB)
            ->patchJson($this->url($order, 'confirm'))
            ->assertStatus(404);

        $this->assertSame('pendiente', $this->statusOf($order));
    }

    /* ======================= Historial, eventos y acciones disponibles ======================= */

    public function test_el_historial_registra_quien_cambio_el_estado(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pagado);

        $this->actingWithToken($this->cocinaA)
            ->patchJson($this->url($order, 'confirm'), ['note' => 'Entra a cocina'])
            ->assertOk();

        $this->actingWithToken($this->clienteA)
            ->getJson($this->url($order, 'history'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.to_status', 'pendiente')
            ->assertJsonPath('data.1.from_status', 'pagado')
            ->assertJsonPath('data.1.to_status', 'confirmado')
            ->assertJsonPath('data.1.changed_by.name', $this->cocinaA->name)
            ->assertJsonPath('data.1.note', 'Entra a cocina');
    }

    public function test_el_historial_de_otro_cliente_no_es_visible(): void
    {
        $ajeno = $this->makeOrder($this->a, $this->clienteA2);

        $this->actingWithToken($this->clienteA)
            ->getJson($this->url($ajeno, 'history'))
            ->assertStatus(404);
    }

    public function test_se_dispara_el_evento_de_cambio_de_estado(): void
    {
        Event::fake([OrderStatusChanged::class]);

        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pagado);

        $this->actingWithToken($this->cocinaA)
            ->patchJson($this->url($order, 'confirm'))
            ->assertOk();

        Event::assertDispatched(
            OrderStatusChanged::class,
            fn (OrderStatusChanged $e) => $e->orderId === $order->id
                && $e->tenantId === $this->a->id
                && $e->from === 'pagado'
                && $e->to === 'confirmado'
                && $e->actorId === $this->cocinaA->id
        );
    }

    public function test_no_se_dispara_el_evento_si_la_transicion_falla(): void
    {
        Event::fake([OrderStatusChanged::class]);

        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pagado);

        $this->actingWithToken($this->cocinaA)
            ->patchJson($this->url($order, 'ready'))
            ->assertStatus(422);

        Event::assertNotDispatched(OrderStatusChanged::class);
    }

    public function test_el_detalle_informa_las_acciones_disponibles_segun_el_rol(): void
    {
        $pendiente = $this->makeOrder($this->a, $this->clienteA);
        $pagado = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pagado);
        $listo = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Listo);

        // Lo no pagado ni siquiera es visible para la cocina
        $this->actingWithToken($this->cocinaA)
            ->getJson("/api/v1/orders/{$pendiente->id}")
            ->assertStatus(404);

        $this->actingWithToken($this->cocinaA)
            ->getJson("/api/v1/orders/{$pagado->id}")
            ->assertOk()
            ->assertJsonPath('data.available_transitions', ['confirmado', 'cancelado']);

        // "pagado" = el front muestra el botón Pagar
        $this->actingWithToken($this->clienteA)
            ->getJson("/api/v1/orders/{$pendiente->id}")
            ->assertOk()
            ->assertJsonPath('data.available_transitions', ['pagado', 'cancelado']);

        $this->actingWithToken($this->clienteA)
            ->getJson("/api/v1/orders/{$pagado->id}")
            ->assertOk()
            ->assertJsonPath('data.available_transitions', ['cancelado']);

        $this->actingWithToken($this->repartidorA)
            ->getJson("/api/v1/orders/{$listo->id}")
            ->assertOk()
            ->assertJsonPath('data.available_transitions', ['en_camino']);

        $this->actingWithToken($this->clienteA)
            ->getJson("/api/v1/orders/{$listo->id}")
            ->assertOk()
            ->assertJsonPath('data.available_transitions', []);
    }
}
