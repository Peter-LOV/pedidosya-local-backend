<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

/**
 * Segunda capa de aislamiento: PostgreSQL filtra a nivel de fila aunque la
 * aplicación "olvide" el filtro (SQL crudo, withoutGlobalScopes, bugs).
 *
 * Requiere conectarse con un rol que NO sea superusuario (los superusuarios
 * ignoran RLS). Si tu .env usa "postgres", estas pruebas se omiten con aviso.
 */
class PostgresRowLevelSecurityTest extends TestCase
{
    use RefreshDatabase, CreatesTenants, CreatesOrders;

    private Tenant $a;
    private Tenant $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useTestJwtSecret();

        $role = DB::selectOne('select rolsuper, rolbypassrls from pg_roles where rolname = current_user');

        if ($role->rolsuper || $role->rolbypassrls) {
            $this->markTestSkipped('El rol de PostgreSQL es SUPERUSER/BYPASSRLS: RLS no aplica. Usa el rol "pedidosya".');
        }

        $this->a = $this->makeTenant('pizza-roma');
        $this->b = $this->makeTenant('burger-house');

        $this->makeOrder($this->a, $this->makeUser($this->a));
        $this->makeOrder($this->a, $this->makeUser($this->a, User::ROLE_CLIENTE, 'otro@pizza-roma.test'));
        $this->makeOrder($this->b, $this->makeUser($this->b));
    }

    protected function tearDown(): void
    {
        Tenancy::forget();
        parent::tearDown();
    }

    public function test_sin_contexto_los_procesos_del_sistema_ven_todo(): void
    {
        $this->assertSame(3, DB::table('orders')->count());
    }

    public function test_sql_crudo_sin_filtro_solo_ve_el_tenant_actual(): void
    {
        Tenancy::set($this->a);

        // Ni el Query Builder sin WHERE ni Eloquent sin scopes saltan la política
        $this->assertSame(2, DB::table('orders')->count());
        $this->assertSame(2, Order::withoutGlobalScopes()->count());
        $this->assertSame(0, DB::table('orders')->where('tenant_id', $this->b->id)->count());
        $this->assertSame(1, DB::table('tenants')->count());

        Tenancy::set($this->b);
        $this->assertSame(1, DB::table('orders')->count());
    }

    public function test_no_se_puede_modificar_filas_de_otro_tenant(): void
    {
        Tenancy::set($this->a);

        $affected = DB::table('orders')
            ->where('tenant_id', $this->b->id)
            ->update(['status' => OrderStatus::Cancelado->value]);

        $this->assertSame(0, $affected);

        Tenancy::forget();
        $this->assertSame(0, DB::table('orders')->where('tenant_id', $this->b->id)->where('status', 'cancelado')->count());
    }

    public function test_no_se_puede_insertar_en_otro_tenant(): void
    {
        Tenancy::set($this->a);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/row-level security/');

        // SAVEPOINT: el error no aborta la transacción de la prueba
        DB::transaction(fn () => DB::table('categories')->insert([
            'tenant_id' => $this->b->id,
            'name' => 'Intruso',
            'is_active' => true,
            'sort_order' => 0,
        ]));
    }

    public function test_la_peticion_http_fija_el_contexto_en_postgresql(): void
    {
        $admin = $this->makeUser($this->a, User::ROLE_ADMIN);

        // Durante la petición, el contexto en PostgreSQL es el tenant del token
        $this->actingWithToken($admin)->getJson('/api/v1/orders')->assertOk()->assertJsonPath('meta.total', 2);

        // Al terminar, TenantMiddleware::terminate lo limpia
        $setting = DB::selectOne("select current_setting('app.current_tenant', true) as v")->v;
        $this->assertTrue($setting === null || $setting === '');
    }

    public function test_las_restricciones_check_protegen_la_integridad(): void
    {
        $order = Order::withoutGlobalScopes()->firstOrFail();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/orders_amounts_check/');

        // total ≠ subtotal + envío
        DB::transaction(fn () => DB::table('orders')->where('id', $order->id)->update(['total' => 999]));
    }

    public function test_el_estado_debe_ser_uno_de_la_maquina_de_estados(): void
    {
        $order = Order::withoutGlobalScopes()->firstOrFail();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/orders_status_check/');

        DB::transaction(fn () => DB::table('orders')->where('id', $order->id)->update(['status' => 'volando']));
    }
}
