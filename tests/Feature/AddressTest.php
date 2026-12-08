<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class AddressTest extends TestCase
{
    use RefreshDatabase, CreatesTenants, CreatesOrders;

    private Tenant $a;
    private User $clienteA;
    private User $clienteA2;
    private User $adminA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useTestJwtSecret();

        $this->a = $this->makeTenant('pizza-roma');
        $this->clienteA = $this->makeUser($this->a, User::ROLE_CLIENTE);
        $this->clienteA2 = $this->makeUser($this->a, User::ROLE_CLIENTE, 'cliente2@pizza-roma.test');
        $this->adminA = $this->makeUser($this->a, User::ROLE_ADMIN);
    }

    public function test_la_primera_direccion_es_predeterminada(): void
    {
        $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/addresses', [
                'label' => 'Casa',
                'address_line' => 'Av. Principal 123',
                'phone' => '0991234567',
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_default', true);
    }

    public function test_marcar_una_direccion_como_predeterminada_quita_la_anterior(): void
    {
        $primera = $this->makeAddress($this->a, $this->clienteA, true);

        $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/addresses', [
                'label' => 'Trabajo',
                'address_line' => 'Calle 10 y Av. 4',
                'is_default' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_default', true);

        $this->assertDatabaseHas('addresses', ['id' => $primera->id, 'is_default' => false]);
    }

    public function test_cada_cliente_solo_ve_sus_direcciones(): void
    {
        $this->makeAddress($this->a, $this->clienteA);
        $ajena = $this->makeAddress($this->a, $this->clienteA2);

        $this->actingWithToken($this->clienteA)
            ->getJson('/api/v1/addresses')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingWithToken($this->clienteA)
            ->getJson("/api/v1/addresses/{$ajena->id}")
            ->assertStatus(404);

        $this->actingWithToken($this->clienteA)
            ->deleteJson("/api/v1/addresses/{$ajena->id}")
            ->assertStatus(404);

        $this->assertDatabaseHas('addresses', ['id' => $ajena->id]);
    }

    public function test_actualizar_y_eliminar_la_propia_direccion(): void
    {
        $address = $this->makeAddress($this->a, $this->clienteA);

        $this->actingWithToken($this->clienteA)
            ->patchJson("/api/v1/addresses/{$address->id}", ['label' => 'Casa de mamá'])
            ->assertOk()
            ->assertJsonPath('data.label', 'Casa de mamá');

        $this->actingWithToken($this->clienteA)
            ->deleteJson("/api/v1/addresses/{$address->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('addresses', ['id' => $address->id]);
    }

    public function test_validacion_de_telefono(): void
    {
        $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/addresses', [
                'label' => 'Casa',
                'address_line' => 'Av. Principal 123',
                'phone' => 'abc',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone');
    }

    public function test_el_admin_no_gestiona_direcciones_de_clientes(): void
    {
        $this->actingWithToken($this->adminA)
            ->getJson('/api/v1/addresses')
            ->assertStatus(403);
    }
}
