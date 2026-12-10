<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\TenantResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * php artisan app:warmup
 *
 * Mitiga la LATENCIA AL LEVANTAR: ejecuta, antes de recibir tráfico, todo lo
 * que de otro modo pagaría la primera petición de cada negocio:
 *   1. abre la conexión a PostgreSQL (handshake TCP + autenticación),
 *   2. verifica que el rol NO sea superusuario (si lo fuera, RLS no aplica),
 *   3. comprueba la caché (Redis) y mide su latencia,
 *   4. precarga en caché todos los tenants activos (TenantResolver).
 *
 * Lo ejecuta docker/entrypoint.sh; también sirve como diagnóstico manual.
 */
class WarmupCommand extends Command
{
    protected $signature = 'app:warmup';

    protected $description = 'Precalienta conexiones y cachés para reducir la latencia del primer request';

    public function handle(TenantResolver $resolver): int
    {
        $ok = true;

        $ok = $this->step('PostgreSQL: conexión', function () {
            $row = DB::selectOne('select current_user as role, version() as version');

            return "{$row->role} · " . explode(',', $row->version)[0];
        }) && $ok;

        $this->step('PostgreSQL: Row Level Security', function () {
            $super = DB::selectOne('select rolsuper, rolbypassrls from pg_roles where rolname = current_user');

            if ($super && ($super->rolsuper || $super->rolbypassrls)) {
                $this->warn('  ⚠ El rol actual es SUPERUSER o BYPASSRLS: PostgreSQL ignorará las políticas RLS.');
                $this->warn('    Conéctate con un rol normal (docker/postgres/init/01-roles.sql).');

                return 'IGNORADA para este rol';
            }

            return config('tenancy.rls') ? 'activa' : 'desactivada (TENANCY_RLS=false)';
        });

        $ok = $this->step('Caché: ' . config('cache.default'), function () {
            Cache::put('warmup:ping', now()->timestamp, 30);

            return Cache::get('warmup:ping') ? 'ok' : 'sin respuesta';
        }) && $ok;

        $ok = $this->step('Caché de tenants', function () use ($resolver) {
            $count = 0;

            Tenant::query()->active()->select('id', 'slug')->orderBy('id')->each(function (Tenant $tenant) use ($resolver, &$count) {
                $resolver->byId($tenant->id);
                $resolver->bySlug($tenant->slug);
                $count++;
            });

            return "{$count} negocios precargados";
        }) && $ok;

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function step(string $label, callable $callback): bool
    {
        $start = microtime(true);

        try {
            $result = $callback();
            $this->line(sprintf('  <info>✔</info> %-32s %7.1f ms  %s', $label, (microtime(true) - $start) * 1000, $result));

            return true;
        } catch (Throwable $e) {
            $this->line(sprintf('  <error>✘</error> %-32s %s', $label, $e->getMessage()));

            return false;
        }
    }
}
