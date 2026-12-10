<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class OrderTest extends TestCase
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
    private User $clienteB;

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
        $this->clienteB = $this->makeUser($this->b, User::ROLE_CLIENTE);
    }

    /* ======================= Crear pedido ======================= */

    public function test_el_cliente_crea_un_pedido_con_totales_historial_y_stock(): void
    {
        $margarita = $this->makeProduct($this->a, 'Margarita', '8.50', 10);
        $cola = $this->makeProduct($this->a, 'Cola', '2.00');
        $address = $this->makeAddress($this->a, $this->clienteA);

        $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/orders', [
                'address_id' => $address->id,
                'notes' => 'Sin cebolla',
                'items' => [
                    ['product_id' => $margarita->id, 'quantity' => 2],
                    ['product_id' => $cola->id, 'quantity' => 1],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pendiente')
            ->assertJsonPath('data.subtotal', '19.00')
            ->assertJsonPath('data.total', '19.00')
            ->assertJsonPath('data.delivery_address', 'Av. Siempre Viva 742 — Frente al parque')
            ->assertJsonCount(2, 'data.items')
            ->assertJsonCount(1, 'data.history')
            ->assertJsonPath('data.history.0.to_status', 'pendiente');

        // El stock controlado baja; el que no se controla (null) no cambia
        $this->assertDatabaseHas('products', ['id' => $margarita->id, 'stock' => 8]);
        $this->assertDatabaseHas('orders', ['user_id' => $this->clienteA->id, 'tenant_id' => $this->a->id]);
    }

    public function test_el_costo_de_envio_se_suma_al_total(): void
    {
        config(['orders.delivery_fee' => 2.5]);

        $product = $this->makeProduct($this->a, 'Margarita', '8.50');
        $address = $this->makeAddress($this->a, $this->clienteA);

        $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/orders', [
                'address_id' => $address->id,
                'items' => [['product_id' => $product->id, 'quantity' => 2]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.subtotal', '17.00')
            ->assertJsonPath('data.delivery_fee', '2.50')
            ->assertJsonPath('data.total', '19.50');
    }

    public function test_el_pedido_conserva_el_precio_aunque_el_producto_cambie(): void
    {
        $product = $this->makeProduct($this->a, 'Margarita', '8.50');
        $address = $this->makeAddress($this->a, $this->clienteA);

        $orderId = $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/orders', [
                'address_id' => $address->id,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ])
            ->assertCreated()
            ->json('data.id');

        Product::withoutGlobalScopes()->whereKey($product->id)->update(['price' => 20]);

        $this->actingWithToken($this->clienteA)
            ->getJson("/api/v1/orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.items.0.unit_price', '8.50')
            ->assertJsonPath('data.total', '8.50');
    }

    public function test_stock_insuficiente_rechaza_el_pedido_sin_dejar_rastros(): void
    {
        $product = $this->makeProduct($this->a, 'Margarita', '8.50', 1);
        $address = $this->makeAddress($this->a, $this->clienteA);

        $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/orders', [
                'address_id' => $address->id,
                'items' => [['product_id' => $product->id, 'quantity' => 2]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items.0.quantity');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 1]);
    }

    public function test_no_se_puede_pedir_un_producto_inactivo(): void
    {
        $inactivo = $this->makeProduct($this->a, 'Hawaiana', '9.50', null, false);
        $address = $this->makeAddress($this->a, $this->clienteA);

        $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/orders', [
                'address_id' => $address->id,
                'items' => [['product_id' => $inactivo->id, 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items.0.product_id');
    }

    public function test_no_se_puede_pedir_un_producto_de_otro_tenant(): void
    {
        $ajeno = $this->makeProduct($this->b, 'Whopper', '7.00');
        $address = $this->makeAddress($this->a, $this->clienteA);

        $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/orders', [
                'address_id' => $address->id,
                'items' => [['product_id' => $ajeno->id, 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items.0.product_id');
    }

    public function test_no_se_puede_usar_la_direccion_de_otro_cliente(): void
    {
        $product = $this->makeProduct($this->a);
        $ajena = $this->makeAddress($this->a, $this->clienteA2);

        $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/orders', [
                'address_id' => $ajena->id,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('address_id');
    }

    public function test_validaciones_de_items(): void
    {
        $product = $this->makeProduct($this->a);
        $address = $this->makeAddress($this->a, $this->clienteA);

        // Sin items
        $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/orders', ['address_id' => $address->id, 'items' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items');

        // Producto repetido
        $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/orders', [
                'address_id' => $address->id,
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 1],
                    ['product_id' => $product->id, 'quantity' => 1],
                ],
            ])
            ->assertStatus(422);

        // Cantidad cero
        $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/orders', [
                'address_id' => $address->id,
                'items' => [['product_id' => $product->id, 'quantity' => 0]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items.0.quantity');
    }

    public function test_solo_el_cliente_puede_crear_pedidos(): void
    {
        $product = $this->makeProduct($this->a);
        $address = $this->makeAddress($this->a, $this->clienteA);

        $payload = [
            'address_id' => $address->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ];

        foreach ([$this->adminA, $this->cocinaA, $this->repartidorA] as $user) {
            $this->actingWithToken($user)
                ->postJson('/api/v1/orders', $payload)
                ->assertStatus(403);
        }
    }

    /* ======================= Listar / detalle por rol ======================= */

    public function test_el_cliente_solo_ve_sus_pedidos(): void
    {
        $this->makeOrder($this->a, $this->clienteA);
        $this->makeOrder($this->a, $this->clienteA);
        $ajeno = $this->makeOrder($this->a, $this->clienteA2);

        $this->actingWithToken($this->clienteA)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->actingWithToken($this->clienteA)
            ->getJson("/api/v1/orders/{$ajeno->id}")
            ->assertStatus(404);
    }

    public function test_la_cocina_solo_ve_pagados_confirmados_y_en_preparacion(): void
    {
        foreach (OrderStatus::cases() as $status) {
            $this->makeOrder($this->a, $this->clienteA, $status);
        }

        $response = $this->actingWithToken($this->cocinaA)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $statuses = collect($response->json('data'))->pluck('status')->all();
        sort($statuses);

        // Lo que no está pagado no entra a cocina
        $this->assertSame(['confirmado', 'en_preparacion', 'pagado'], $statuses);
    }

    public function test_el_repartidor_ve_los_listos_y_solo_sus_pedidos_en_camino(): void
    {
        $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pendiente);
        $this->makeOrder($this->a, $this->clienteA, OrderStatus::Listo);
        $propio = $this->makeOrder($this->a, $this->clienteA, OrderStatus::EnCamino, $this->repartidorA);
        $ajeno = $this->makeOrder($this->a, $this->clienteA, OrderStatus::EnCamino, $this->repartidorA2);
        $this->makeOrder($this->a, $this->clienteA, OrderStatus::Entregado, $this->repartidorA);

        $this->actingWithToken($this->repartidorA)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->actingWithToken($this->repartidorA)
            ->getJson("/api/v1/orders/{$propio->id}")
            ->assertOk();

        $this->actingWithToken($this->repartidorA)
            ->getJson("/api/v1/orders/{$ajeno->id}")
            ->assertStatus(404);
    }

    public function test_el_admin_ve_todos_los_pedidos_de_su_tenant_y_ninguno_de_otro(): void
    {
        $this->makeOrder($this->a, $this->clienteA);
        $this->makeOrder($this->a, $this->clienteA2, OrderStatus::Entregado);
        $this->makeOrder($this->a, $this->clienteA, OrderStatus::Cancelado);
        $ajeno = $this->makeOrder($this->b, $this->clienteB);

        $this->actingWithToken($this->adminA)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->actingWithToken($this->adminA)
            ->getJson("/api/v1/orders/{$ajeno->id}")
            ->assertStatus(404);
    }

    public function test_el_detalle_incluye_items_cliente_e_historial(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA);

        $this->actingWithToken($this->adminA)
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.customer.email', $this->clienteA->email)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonCount(1, 'data.history');
    }

    public function test_filtro_por_estado(): void
    {
        $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pendiente);
        $this->makeOrder($this->a, $this->clienteA, OrderStatus::Entregado);

        $this->actingWithToken($this->adminA)
            ->getJson('/api/v1/orders?status=entregado')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.status', 'entregado');

        $this->actingWithToken($this->adminA)
            ->getJson('/api/v1/orders?status=inventado')
            ->assertStatus(422);
    }
}
