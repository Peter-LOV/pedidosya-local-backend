<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class DashboardAndSettingsTest extends TestCase
{
    use RefreshDatabase, CreatesTenants, CreatesOrders;

    private Tenant $a;
    private Tenant $b;
    private User $adminA;
    private User $clienteA;
    private User $cocinaA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useTestJwtSecret();

        $this->a = $this->makeTenant('pizza-roma');
        $this->b = $this->makeTenant('burger-house');
        $this->adminA = $this->makeUser($this->a, User::ROLE_ADMIN);
        $this->clienteA = $this->makeUser($this->a, User::ROLE_CLIENTE);
        $this->cocinaA = $this->makeUser($this->a, User::ROLE_COCINA);
    }

    /* ======================= Dashboard ======================= */

    public function test_el_admin_ve_las_metricas_de_su_negocio(): void
    {
        $this->makeOrder($this->a, $this->clienteA, OrderStatus::Entregado);  // 10.00
        $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pagado);     // 10.00
        $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pendiente);  // no cuenta como venta
        $this->makeOrder($this->a, $this->clienteA, OrderStatus::Cancelado);  // no cuenta como venta
        $this->makeOrder($this->b, $this->makeUser($this->b), OrderStatus::Entregado); // otro negocio

        $this->actingWithToken($this->adminA)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.today.orders', 4)
            ->assertJsonPath('data.today.cancelled', 1)
            ->assertJsonPath('data.today.awaiting_payment', 1)
            ->assertJsonPath('data.today.revenue', '20.00')
            ->assertJsonPath('data.today.avg_ticket', '10.00')
            ->assertJsonPath('data.today_by_status.entregado', 1)
            ->assertJsonCount(7, 'data.last_7_days');
    }

    public function test_el_dashboard_se_invalida_al_cambiar_un_pedido(): void
    {
        $order = $this->makeOrder($this->a, $this->clienteA, OrderStatus::Pagado);

        $this->actingWithToken($this->adminA)->getJson('/api/v1/dashboard')
            ->assertJsonPath('data.today.cancelled', 0);

        $this->actingWithToken($this->adminA)
            ->patchJson("/api/v1/orders/{$order->id}/cancel", ['reason' => 'Sin stock'])
            ->assertOk();

        $this->actingWithToken($this->adminA)->getJson('/api/v1/dashboard')
            ->assertJsonPath('data.today.cancelled', 1);
    }

    public function test_solo_el_admin_ve_el_dashboard(): void
    {
        $this->actingWithToken($this->clienteA)->getJson('/api/v1/dashboard')->assertStatus(403);
        $this->actingWithToken($this->cocinaA)->getJson('/api/v1/dashboard')->assertStatus(403);
    }

    /* ======================= Configuración del negocio (JSONB) ======================= */

    public function test_el_admin_configura_el_negocio_y_los_settings_se_fusionan(): void
    {
        $this->actingWithToken($this->adminA)
            ->patchJson('/api/v1/tenant', [
                'phone' => '0991112233',
                'settings' => [
                    'delivery_fee' => 1.75,
                    'opening_hours' => ['lun' => '11:00-22:00', 'dom' => 'cerrado'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.phone', '0991112233')
            ->assertJsonPath('data.delivery_fee', '1.75')
            ->assertJsonPath('data.settings.opening_hours.dom', 'cerrado');

        // Un segundo PATCH parcial no borra lo anterior
        $this->actingWithToken($this->adminA)
            ->patchJson('/api/v1/tenant', ['settings' => ['min_order' => 5]])
            ->assertOk()
            ->assertJsonPath('data.settings.delivery_fee', 1.75)
            ->assertJsonPath('data.settings.min_order', 5);

        // Validación del horario y de claves desconocidas
        $this->actingWithToken($this->adminA)
            ->patchJson('/api/v1/tenant', ['settings' => ['opening_hours' => ['lun' => '25:00-99:00']]])
            ->assertStatus(422);

        $this->actingWithToken($this->adminA)
            ->patchJson('/api/v1/tenant', ['settings' => ['hack' => true]])
            ->assertStatus(422);

        // Solo el admin
        $this->actingWithToken($this->clienteA)
            ->patchJson('/api/v1/tenant', ['name' => 'X'])
            ->assertStatus(403);
    }

    public function test_el_costo_de_envio_del_negocio_se_aplica_a_los_pedidos(): void
    {
        $this->a->update(['settings' => ['delivery_fee' => 2]]);
        $product = $this->makeProduct($this->a, 'Margarita', '8.50');
        $address = $this->makeAddress($this->a, $this->clienteA);

        $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/orders', [
                'address_id' => $address->id,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.delivery_fee', '2.00')
            ->assertJsonPath('data.total', '10.50');
    }

    public function test_un_negocio_cerrado_no_recibe_pedidos(): void
    {
        $this->a->update(['settings' => ['is_open' => false]]);
        $product = $this->makeProduct($this->a, 'Margarita', '8.50');
        $address = $this->makeAddress($this->a, $this->clienteA);

        $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/orders', [
                'address_id' => $address->id,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('tenant');
    }

    public function test_el_tenant_cacheado_funciona_con_un_store_que_serializa(): void
    {
        // Redis/database serializan; Laravel 13 no deserializa objetos (serializable_classes=false).
        // El resolver debe cachear arrays, no modelos.
        config(['cache.default' => 'database']);

        $this->actingWithToken($this->adminA)->getJson('/api/v1/tenant')->assertOk();   // guarda en caché
        $this->actingWithToken($this->adminA)->getJson('/api/v1/tenant')->assertOk()   // lee de caché
            ->assertJsonPath('data.slug', 'pizza-roma');

        $this->withHeader('X-Tenant', 'pizza-roma')
            ->postJson('/api/v1/auth/login', ['email' => $this->adminA->email, 'password' => 'password'])
            ->assertOk();
    }

    public function test_suspender_un_negocio_invalida_su_cache_al_instante(): void
    {
        // Primera petición: el tenant queda en caché (TenantResolver)
        $this->actingWithToken($this->adminA)->getJson('/api/v1/tenant')->assertOk();

        $this->artisan('tenant:status', ['slug' => 'pizza-roma', '--suspend' => true])->assertSuccessful();

        $this->actingWithToken($this->adminA)
            ->getJson('/api/v1/tenant')
            ->assertStatus(403)
            ->assertJsonPath('message', 'Este negocio está suspendido.');

        $this->artisan('tenant:status', ['slug' => 'pizza-roma', '--activate' => true])->assertSuccessful();

        $this->actingWithToken($this->adminA)->getJson('/api/v1/tenant')->assertOk();
    }
}
