<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seguridad Capa 2 — "PostgreSQL filtra datos a nivel de fila".
 *
 * Row Level Security (RLS) es la segunda barrera del aislamiento multitenant,
 * por DEBAJO del TenantScope de Eloquent:
 *
 *   TenantMiddleware  ──> Tenancy::set($tenant)
 *        │                   ├─ Eloquent: WHERE tenant_id = X     (capa 1, aplicación)
 *        │                   └─ PostgreSQL: set_config('app.current_tenant', X)
 *        ▼
 *   Políticas RLS: aunque una consulta olvide el filtro (SQL crudo,
 *   withoutGlobalScopes, un bug), PostgreSQL solo devuelve/modifica filas
 *   del tenant actual.                                         (capa 2, base de datos)
 *
 * Sin contexto (migraciones, seeders, workers, registro de un negocio nuevo)
 * la variable está vacía y la política no restringe: esos procesos no actúan
 * "en nombre de" un tenant. Los jobs que sí lo hacen llaman Tenancy::set().
 *
 * FORCE ROW LEVEL SECURITY hace que la política se aplique también al dueño de
 * las tablas (el rol de la app). Los SUPERUSER la ignoran siempre: por eso la
 * app debe conectarse con un rol normal (docker/postgres/init/01-roles.sql).
 */
return new class extends Migration
{
    /** Tablas con columna tenant_id */
    private const TENANT_TABLES = [
        'users',
        'categories',
        'products',
        'tags',
        'product_tag',
        'addresses',
        'orders',
        'order_items',
        'order_status_histories',
        'payments',
    ];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION app_current_tenant() RETURNS bigint
            LANGUAGE sql STABLE
            AS $$ SELECT NULLIF(current_setting('app.current_tenant', true), '')::bigint $$;
        SQL);

        foreach (self::TENANT_TABLES as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement(
                "CREATE POLICY tenant_isolation ON {$table}
                    USING (app_current_tenant() IS NULL OR tenant_id = app_current_tenant())
                    WITH CHECK (app_current_tenant() IS NULL OR tenant_id = app_current_tenant())"
            );
        }

        // El propio negocio: con contexto, un tenant solo "ve" su fila.
        DB::statement('ALTER TABLE tenants ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE tenants FORCE ROW LEVEL SECURITY');
        DB::statement(
            'CREATE POLICY tenant_isolation ON tenants
                USING (app_current_tenant() IS NULL OR id = app_current_tenant())
                WITH CHECK (app_current_tenant() IS NULL OR id = app_current_tenant())'
        );
    }

    public function down(): void
    {
        foreach ([...self::TENANT_TABLES, 'tenants'] as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }

        DB::statement('DROP FUNCTION IF EXISTS app_current_tenant()');
    }
};
