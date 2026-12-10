<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class TagsAndHealthTest extends TestCase
{
    use RefreshDatabase, CreatesTenants, CreatesOrders;

    private Tenant $a;
    private Tenant $b;
    private User $adminA;
    private User $clienteA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useTestJwtSecret();

        $this->a = $this->makeTenant('pizza-roma');
        $this->b = $this->makeTenant('burger-house');
        $this->adminA = $this->makeUser($this->a, User::ROLE_ADMIN);
        $this->clienteA = $this->makeUser($this->a, User::ROLE_CLIENTE);
    }

    /* ======================= Relación N:M productos ↔ etiquetas ======================= */

    public function test_el_admin_etiqueta_productos_y_el_cliente_filtra_por_etiqueta(): void
    {
        $vegano = $this->actingWithToken($this->adminA)
            ->postJson('/api/v1/tags', ['name' => 'Vegano'])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'vegano')
            ->json('data.id');

        $picante = $this->actingWithToken($this->adminA)
            ->postJson('/api/v1/tags', ['name' => 'Picante'])
            ->json('data.id');

        $this->actingWithToken($this->adminA)
            ->postJson('/api/v1/tags', ['name' => 'vegano'])
            ->assertStatus(422); // slug único por negocio

        $this->actingWithToken($this->adminA)
            ->postJson('/api/v1/products', [
                'name' => 'Ensalada', 'price' => 5, 'tag_ids' => [$vegano, $picante],
            ])
            ->assertCreated()
            ->assertJsonCount(2, 'data.tags');

        $this->actingWithToken($this->adminA)
            ->postJson('/api/v1/products', ['name' => 'Pepperoni', 'price' => 9, 'tag_ids' => [$picante]])
            ->assertCreated();

        $this->actingWithToken($this->clienteA)
            ->getJson('/api/v1/products?tag=vegano')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Ensalada');

        $this->actingWithToken($this->clienteA)
            ->getJson('/api/v1/products?tag=picante')
            ->assertJsonPath('meta.total', 2);

        // La tabla puente lleva el tenant del producto (para RLS)
        $this->assertDatabaseHas('product_tag', ['tag_id' => $vegano, 'tenant_id' => $this->a->id]);
    }

    public function test_no_se_pueden_usar_etiquetas_de_otro_negocio(): void
    {
        $ajena = Tag::withoutGlobalScopes()->create(['tenant_id' => $this->b->id, 'name' => 'Ajena', 'slug' => 'ajena']);

        $this->actingWithToken($this->adminA)
            ->postJson('/api/v1/products', ['name' => 'X', 'price' => 1, 'tag_ids' => [$ajena->id]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('tag_ids.0');

        $this->actingWithToken($this->adminA)->deleteJson("/api/v1/tags/{$ajena->id}")->assertStatus(404);
    }

    public function test_la_busqueda_del_catalogo_no_distingue_mayusculas(): void
    {
        $this->makeProduct($this->a, 'Pizza Margarita');

        $this->actingWithToken($this->clienteA)
            ->getJson('/api/v1/products?search=MARGA')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    /* ======================= Salud y latencia ======================= */

    public function test_liveness_no_depende_de_la_base_de_datos(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('status', 'ok');
    }

    public function test_readiness_verifica_postgresql_cache_y_cola(): void
    {
        $response = $this->getJson('/api/v1/health/ready')
            ->assertOk()
            ->assertJsonPath('status', 'ready')
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('checks.cache.status', 'ok')
            ->assertJsonPath('checks.queue.status', 'ok');

        $this->assertStringStartsWith('PostgreSQL', $response->json('checks.database.engine'));
    }

    public function test_cada_respuesta_informa_su_latencia(): void
    {
        $response = $this->actingWithToken($this->clienteA)->getJson('/api/v1/products')->assertOk();

        $this->assertMatchesRegularExpression('/^\d+(\.\d)?ms$/', $response->headers->get('X-Response-Time'));
        $this->assertStringContainsString('db;dur=', $response->headers->get('Server-Timing'));
    }

    public function test_la_documentacion_openapi_esta_disponible(): void
    {
        $this->get('/docs')->assertOk()->assertSee('swagger-ui', false);
        $this->get('/docs/openapi.yaml')->assertOk()->assertSee('openapi: 3', false);
    }
}
