<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase, CreatesTenants;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useTestJwtSecret();
    }

    public function test_login_sin_header_de_tenant_devuelve_400(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'a@b.com', 'password' => 'password'])
            ->assertStatus(400);
    }

    public function test_login_correcto_devuelve_token_y_usuario(): void
    {
        $tenant = $this->makeTenant('pizza-roma');
        $this->makeUser($tenant, User::ROLE_ADMIN);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@pizza-roma.test',
            'password' => 'password',
        ], ['X-Tenant' => 'pizza-roma'])
            ->assertOk()
            ->assertJsonStructure(['access_token', 'token_type', 'expires_in', 'user' => ['id', 'email', 'role']])
            ->assertJsonPath('user.role', 'admin');
    }

    public function test_login_con_password_incorrecto_devuelve_401(): void
    {
        $tenant = $this->makeTenant('pizza-roma');
        $this->makeUser($tenant, User::ROLE_ADMIN);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@pizza-roma.test',
            'password' => 'incorrecta',
        ], ['X-Tenant' => 'pizza-roma'])->assertStatus(401);
    }

    public function test_credenciales_de_un_tenant_no_sirven_en_otro(): void
    {
        $a = $this->makeTenant('pizza-roma');
        $this->makeTenant('burger-house');
        $this->makeUser($a, User::ROLE_ADMIN);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@pizza-roma.test',
            'password' => 'password',
        ], ['X-Tenant' => 'burger-house'])->assertStatus(401);
    }

    public function test_tenant_suspendido_no_puede_iniciar_sesion(): void
    {
        $tenant = $this->makeTenant('sushi-go', active: false);
        $this->makeUser($tenant, User::ROLE_ADMIN);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@sushi-go.test',
            'password' => 'password',
        ], ['X-Tenant' => 'sushi-go'])->assertStatus(403);
    }

    public function test_tenant_inexistente_devuelve_404(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'a@b.com',
            'password' => 'password',
        ], ['X-Tenant' => 'no-existe'])->assertStatus(404);
    }

    public function test_me_sin_token_devuelve_401(): void
    {
        $this->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_me_con_token_devuelve_usuario_y_tenant(): void
    {
        $tenant = $this->makeTenant('pizza-roma');
        $user = $this->makeUser($tenant, User::ROLE_COCINA);

        $this->actingWithToken($user)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.role', 'cocina')
            ->assertJsonPath('tenant.slug', 'pizza-roma');
    }

    public function test_token_de_un_tenant_con_header_de_otro_devuelve_403(): void
    {
        $a = $this->makeTenant('pizza-roma');
        $this->makeTenant('burger-house');
        $user = $this->makeUser($a, User::ROLE_ADMIN);

        $this->actingWithToken($user)
            ->getJson('/api/v1/auth/me', ['X-Tenant' => 'burger-house'])
            ->assertStatus(403);
    }

    public function test_logout_invalida_el_token(): void
    {
        $tenant = $this->makeTenant('pizza-roma');
        $user = $this->makeUser($tenant, User::ROLE_ADMIN);

        $this->actingWithToken($user);

        $this->postJson('/api/v1/auth/logout')->assertOk();

        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_auto_registro_crea_siempre_un_cliente(): void
    {
        $this->makeTenant('pizza-roma');

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Cliente Nuevo',
            'email' => 'nuevo@correo.test',
            'password' => 'secreta123',
            'role' => 'admin', // intento de escalar privilegios: debe ignorarse
        ], ['X-Tenant' => 'pizza-roma'])
            ->assertCreated()
            ->assertJsonPath('user.role', 'cliente')
            ->assertJsonStructure(['access_token']);
    }

    public function test_mismo_email_se_permite_en_tenants_distintos_pero_no_en_el_mismo(): void
    {
        $this->makeTenant('pizza-roma');
        $this->makeTenant('burger-house');

        $body = ['name' => 'Ana', 'email' => 'ana@correo.test', 'password' => 'secreta123'];

        $this->postJson('/api/v1/auth/register', $body, ['X-Tenant' => 'pizza-roma'])->assertCreated();
        $this->postJson('/api/v1/auth/register', $body, ['X-Tenant' => 'burger-house'])->assertCreated();
        $this->postJson('/api/v1/auth/register', $body, ['X-Tenant' => 'pizza-roma'])->assertStatus(422);
    }

    public function test_registro_de_tenant_crea_negocio_admin_y_token(): void
    {
        $this->postJson('/api/v1/tenants/register', [
            'name' => 'Nuevo Negocio',
            'admin_name' => 'Dueño',
            'admin_email' => 'dueno@nuevo.test',
            'admin_password' => 'secreta123',
        ])
            ->assertCreated()
            ->assertJsonPath('tenant.slug', 'nuevo-negocio')
            ->assertJsonPath('user.role', 'admin')
            ->assertJsonStructure(['access_token']);

        $this->assertDatabaseHas('tenants', ['slug' => 'nuevo-negocio']);
        $this->assertDatabaseHas('users', ['email' => 'dueno@nuevo.test', 'role' => 'admin']);
    }
}
