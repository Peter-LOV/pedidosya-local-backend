<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

/**
 * Sprint 7 · Tablero de comandas del frontend.
 * GET /orders?with_items=1 trae los productos de cada pedido en la MISMA
 * consulta paginada (eager loading), para no pedir el detalle uno por uno.
 */
class KitchenBoardTest extends TestCase
{
    use RefreshDatabase, CreatesTenants, CreatesOrders;

    private Tenant $tenant;
    private User $cliente;
    private User $cocina;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useTestJwtSecret();

        $this->tenant = $this->makeTenant('pizza-roma');
        $this->cliente = $this->makeUser($this->tenant, User::ROLE_CLIENTE);
        $this->cocina = $this->makeUser($this->tenant, User::ROLE_COCINA);
    }

    private function paidOrder()
    {
        $order = $this->makeOrder($this->tenant, $this->cliente);

        $this->actingWithToken($this->cliente)
            ->postJson("/api/v1/orders/{$order->id}/pay", ['method' => 'tarjeta', 'card_token' => 'tok_visa'])
            ->assertOk();

        return $order;
    }

    public function test_cocina_recibe_los_productos_con_with_items(): void
    {
        $order = $this->paidOrder();

        $response = $this->actingWithToken($this->cocina)
            ->getJson('/api/v1/orders?per_page=50&with_items=1')
            ->assertOk()
            ->assertJsonPath('data.0.id', $order->id)
            ->assertJsonPath('data.0.status', 'pagado')
            ->assertJsonStructure(['data' => [['items' => [['product_name', 'quantity', 'notes']]]]]);

        $this->assertNotEmpty($response->json('data.0.items'));
        $this->assertContains('confirmado', $response->json('data.0.available_transitions'));
    }

    public function test_sin_with_items_el_listado_no_incluye_productos(): void
    {
        $this->paidOrder();

        $this->actingWithToken($this->cocina)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonMissingPath('data.0.items');
    }

    public function test_with_items_valida_que_sea_booleano(): void
    {
        $this->actingWithToken($this->cocina)
            ->getJson('/api/v1/orders?with_items=talvez')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('with_items');
    }
}
