<?php

namespace Tests\Feature;

use App\Exceptions\TenantNotResolvedException;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase, CreatesTenants;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useTestJwtSecret();
    }

    public function test_el_scope_lanza_excepcion_si_no_hay_contexto_de_tenant(): void
    {
        $this->expectException(TenantNotResolvedException::class);

        User::count();
    }

    public function test_el_scope_filtra_por_el_tenant_del_contexto(): void
    {
        $a = $this->makeTenant('pizza-roma');
        $b = $this->makeTenant('burger-house');
        $this->makeUser($a, User::ROLE_ADMIN);
        $this->makeUser($a, User::ROLE_CLIENTE);
        $this->makeUser($b, User::ROLE_ADMIN);

        Tenancy::set($a);
        $this->assertSame(2, User::count());

        Tenancy::set($b);
        $this->assertSame(1, User::count());

        Tenancy::forget();
    }

    public function test_el_admin_solo_lista_usuarios_de_su_tenant(): void
    {
        $a = $this->makeTenant('pizza-roma');
        $b = $this->makeTenant('burger-house');
        $adminA = $this->makeUser($a, User::ROLE_ADMIN);
        $this->makeUser($a, User::ROLE_CLIENTE);
        $this->makeUser($b, User::ROLE_ADMIN);
        $this->makeUser($b, User::ROLE_CLIENTE);
        $this->makeUser($b, User::ROLE_COCINA);

        $response = $this->actingWithToken($adminA)
            ->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        foreach ($response->json('data') as $row) {
            $this->assertSame($a->id, $row['tenant_id']);
        }
    }

    public function test_no_se_puede_ver_un_usuario_de_otro_tenant_por_id(): void
    {
        $a = $this->makeTenant('pizza-roma');
        $b = $this->makeTenant('burger-house');
        $adminA = $this->makeUser($a, User::ROLE_ADMIN);
        $victima = $this->makeUser($b, User::ROLE_CLIENTE);

        $this->actingWithToken($adminA)
            ->getJson("/api/v1/users/{$victima->id}")
            ->assertStatus(404);
    }

    public function test_no_se_puede_modificar_un_usuario_de_otro_tenant(): void
    {
        $a = $this->makeTenant('pizza-roma');
        $b = $this->makeTenant('burger-house');
        $adminA = $this->makeUser($a, User::ROLE_ADMIN);
        $victima = $this->makeUser($b, User::ROLE_CLIENTE);

        $this->actingWithToken($adminA)
            ->patchJson("/api/v1/users/{$victima->id}", ['name' => 'Hackeado'])
            ->assertStatus(404);

        $this->assertDatabaseMissing('users', ['id' => $victima->id, 'name' => 'Hackeado']);
    }

    public function test_un_cliente_no_puede_listar_usuarios(): void
    {
        $a = $this->makeTenant('pizza-roma');
        $cliente = $this->makeUser($a, User::ROLE_CLIENTE);

        $this->actingWithToken($cliente)
            ->getJson('/api/v1/users')
            ->assertStatus(403);
    }

    public function test_el_admin_crea_usuarios_de_su_propio_tenant(): void
    {
        $a = $this->makeTenant('pizza-roma');
        $adminA = $this->makeUser($a, User::ROLE_ADMIN);

        $this->actingWithToken($adminA)
            ->postJson('/api/v1/users', [
                'name' => 'Chef',
                'email' => 'chef@pizza-roma.test',
                'password' => 'secreta123',
                'role' => 'cocina',
                'tenant_id' => 999, // debe ignorarse
            ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'cocina')
            ->assertJsonPath('data.tenant_id', $a->id);
    }

    public function test_el_admin_no_puede_quitarse_su_propio_rol(): void
    {
        $a = $this->makeTenant('pizza-roma');
        $adminA = $this->makeUser($a, User::ROLE_ADMIN);

        $this->actingWithToken($adminA)
            ->patchJson("/api/v1/users/{$adminA->id}", ['role' => 'cliente'])
            ->assertStatus(422);
    }
}
