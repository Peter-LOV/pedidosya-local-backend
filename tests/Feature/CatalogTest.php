<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase, CreatesTenants;

    private Tenant $a;
    private Tenant $b;
    private User $adminA;
    private User $clienteA;
    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useTestJwtSecret();

        $this->a = $this->makeTenant('pizza-roma');
        $this->b = $this->makeTenant('burger-house');
        $this->adminA = $this->makeUser($this->a, User::ROLE_ADMIN);
        $this->clienteA = $this->makeUser($this->a, User::ROLE_CLIENTE);
        $this->adminB = $this->makeUser($this->b, User::ROLE_ADMIN);
    }

    /* ---------- helpers (sin contexto de tenant => withoutGlobalScopes) ---------- */

    private function category(Tenant $tenant, string $name = 'Pizzas', bool $active = true): Category
    {
        return Category::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'is_active' => $active,
        ]);
    }

    private function product(Tenant $tenant, string $name = 'Margarita', bool $active = true, ?Category $category = null): Product
    {
        return Product::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'category_id' => $category?->id,
            'name' => $name,
            'price' => 8.50,
            'is_active' => $active,
        ]);
    }

    /* ---------- categorías ---------- */

    public function test_admin_crea_categoria_en_su_tenant(): void
    {
        $this->actingWithToken($this->adminA)
            ->postJson('/api/v1/categories', ['name' => 'Pizzas'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Pizzas')
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('categories', ['name' => 'Pizzas', 'tenant_id' => $this->a->id]);
    }

    public function test_nombre_de_categoria_unico_por_tenant(): void
    {
        $this->category($this->a, 'Pizzas');
        $this->category($this->b, 'Postres');

        // Duplicado en el mismo tenant => 422
        $this->actingWithToken($this->adminA)
            ->postJson('/api/v1/categories', ['name' => 'Pizzas'])
            ->assertStatus(422);

        // Mismo nombre que existe en OTRO tenant => permitido
        $this->actingWithToken($this->adminA)
            ->postJson('/api/v1/categories', ['name' => 'Postres'])
            ->assertCreated();
    }

    public function test_cliente_no_puede_crear_categorias(): void
    {
        $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/categories', ['name' => 'Pizzas'])
            ->assertStatus(403);
    }

    public function test_categoria_con_productos_no_se_puede_eliminar(): void
    {
        $category = $this->category($this->a);
        $this->product($this->a, 'Margarita', true, $category);

        $this->actingWithToken($this->adminA)
            ->deleteJson("/api/v1/categories/{$category->id}")
            ->assertStatus(409);
    }

    public function test_categoria_vacia_se_elimina_con_soft_delete(): void
    {
        $category = $this->category($this->a);

        $this->actingWithToken($this->adminA)
            ->deleteJson("/api/v1/categories/{$category->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('categories', ['id' => $category->id]);
    }

    public function test_admin_de_otro_tenant_no_ve_ni_modifica_categorias_ajenas(): void
    {
        $category = $this->category($this->b, 'Hamburguesas');

        $this->actingWithToken($this->adminA)
            ->getJson("/api/v1/categories/{$category->id}")
            ->assertStatus(404);

        $this->actingWithToken($this->adminA)
            ->patchJson("/api/v1/categories/{$category->id}", ['name' => 'Hackeada'])
            ->assertStatus(404);

        $this->assertDatabaseMissing('categories', ['id' => $category->id, 'name' => 'Hackeada']);
    }

    public function test_cliente_solo_ve_categorias_activas(): void
    {
        $this->category($this->a, 'Pizzas', true);
        $this->category($this->a, 'Oculta', false);

        $this->actingWithToken($this->clienteA)
            ->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Pizzas');
    }

    /* ---------- productos ---------- */

    public function test_admin_crea_producto_con_categoria_propia(): void
    {
        $category = $this->category($this->a);

        $this->actingWithToken($this->adminA)
            ->postJson('/api/v1/products', [
                'name' => 'Margarita',
                'price' => 8.5,
                'stock' => 10,
                'category_id' => $category->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.price', '8.50')
            ->assertJsonPath('data.category.name', 'Pizzas')
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('products', ['name' => 'Margarita', 'tenant_id' => $this->a->id]);
    }

    public function test_no_se_puede_usar_una_categoria_de_otro_tenant(): void
    {
        $ajena = $this->category($this->b, 'Hamburguesas');

        $this->actingWithToken($this->adminA)
            ->postJson('/api/v1/products', [
                'name' => 'Intruso',
                'price' => 5,
                'category_id' => $ajena->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('category_id');
    }

    public function test_el_tenant_id_enviado_en_la_peticion_se_ignora(): void
    {
        $this->actingWithToken($this->adminA)
            ->postJson('/api/v1/products', [
                'name' => 'Margarita',
                'price' => 8.5,
                'tenant_id' => $this->b->id,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('products', ['name' => 'Margarita', 'tenant_id' => $this->a->id]);
        $this->assertDatabaseMissing('products', ['name' => 'Margarita', 'tenant_id' => $this->b->id]);
    }

    public function test_validacion_de_precio_negativo(): void
    {
        $this->actingWithToken($this->adminA)
            ->postJson('/api/v1/products', ['name' => 'Gratis', 'price' => -1])
            ->assertStatus(422)
            ->assertJsonValidationErrors('price');
    }

    public function test_cliente_no_puede_crear_ni_borrar_productos(): void
    {
        $product = $this->product($this->a);

        $this->actingWithToken($this->clienteA)
            ->postJson('/api/v1/products', ['name' => 'X', 'price' => 1])
            ->assertStatus(403);

        $this->actingWithToken($this->clienteA)
            ->deleteJson("/api/v1/products/{$product->id}")
            ->assertStatus(403);
    }

    public function test_el_listado_solo_incluye_productos_del_tenant(): void
    {
        $this->product($this->a, 'A1');
        $this->product($this->a, 'A2');
        $this->product($this->b, 'B1');
        $this->product($this->b, 'B2');
        $this->product($this->b, 'B3');

        $this->actingWithToken($this->adminA)
            ->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_no_se_puede_acceder_a_un_producto_de_otro_tenant_por_id(): void
    {
        $ajeno = $this->product($this->b, 'Whopper');

        $auth = $this->actingWithToken($this->adminA);

        $auth->getJson("/api/v1/products/{$ajeno->id}")->assertStatus(404);
        $auth->patchJson("/api/v1/products/{$ajeno->id}", ['name' => 'Hackeado'])->assertStatus(404);
        $auth->deleteJson("/api/v1/products/{$ajeno->id}")->assertStatus(404);

        $this->assertDatabaseHas('products', ['id' => $ajeno->id, 'name' => 'Whopper', 'deleted_at' => null]);
    }

    public function test_cliente_solo_ve_productos_activos(): void
    {
        $this->product($this->a, 'Visible', true);
        $oculto = $this->product($this->a, 'Oculto', false);

        $this->actingWithToken($this->clienteA)
            ->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Visible');

        $this->actingWithToken($this->clienteA)
            ->getJson("/api/v1/products/{$oculto->id}")
            ->assertStatus(404);
    }

    public function test_admin_ve_tambien_los_productos_inactivos(): void
    {
        $this->product($this->a, 'Visible', true);
        $this->product($this->a, 'Oculto', false);

        $this->actingWithToken($this->adminA)
            ->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_toggle_activa_y_desactiva_un_producto(): void
    {
        $product = $this->product($this->a);

        $this->actingWithToken($this->adminA)
            ->patchJson("/api/v1/products/{$product->id}/toggle")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->actingWithToken($this->adminA)
            ->patchJson("/api/v1/products/{$product->id}/toggle")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);
    }

    public function test_eliminar_producto_es_soft_delete(): void
    {
        $product = $this->product($this->a);

        $this->actingWithToken($this->adminA)
            ->deleteJson("/api/v1/products/{$product->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('products', ['id' => $product->id]);

        $this->actingWithToken($this->adminA)
            ->getJson("/api/v1/products/{$product->id}")
            ->assertStatus(404);
    }

    public function test_filtros_por_categoria_y_busqueda(): void
    {
        $pizzas = $this->category($this->a, 'Pizzas');
        $bebidas = $this->category($this->a, 'Bebidas');
        $this->product($this->a, 'Pepperoni', true, $pizzas);
        $this->product($this->a, 'Margarita', true, $pizzas);
        $this->product($this->a, 'Cola', true, $bebidas);

        $this->actingWithToken($this->adminA)
            ->getJson("/api/v1/products?category_id={$bebidas->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Cola');

        $this->actingWithToken($this->adminA)
            ->getJson('/api/v1/products?search=pepp')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Pepperoni');
    }
}
