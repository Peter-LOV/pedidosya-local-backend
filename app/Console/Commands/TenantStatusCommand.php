<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;

/**
 * php artisan tenant:status pizza-roma --suspend
 * php artisan tenant:status pizza-roma --activate
 * php artisan tenant:status                       (lista todos)
 *
 * RF-01.2 Activar / suspender un tenant. Es una operación de la PLATAFORMA
 * (no de un negocio), por eso vive en la consola y no en la API pública.
 * Un negocio suspendido recibe 403 en todas sus peticiones (TenantMiddleware);
 * el cambio es inmediato porque Tenant::booted() invalida la caché.
 */
class TenantStatusCommand extends Command
{
    protected $signature = 'tenant:status {slug? : Slug del negocio} {--suspend} {--activate}';

    protected $description = 'Lista, activa o suspende negocios (tenants)';

    public function handle(): int
    {
        $slug = $this->argument('slug');

        if (! $slug) {
            $this->table(
                ['ID', 'Slug', 'Nombre', 'Activo', 'Usuarios'],
                Tenant::query()
                    ->withCount(['users' => fn ($q) => $q->withoutGlobalScopes()]) // consola: sin contexto de tenant
                    ->orderBy('id')->get()
                    ->map(fn (Tenant $t) => [$t->id, $t->slug, $t->name, $t->is_active ? 'sí' : 'NO', $t->users_count])
            );

            return self::SUCCESS;
        }

        $tenant = Tenant::query()->where('slug', $slug)->first();

        if (! $tenant) {
            $this->error("No existe el negocio «{$slug}».");

            return self::FAILURE;
        }

        if ($this->option('suspend') === $this->option('activate')) {
            $this->info("{$tenant->name}: " . ($tenant->is_active ? 'activo' : 'suspendido'));
            $this->line('Usa --suspend o --activate para cambiarlo.');

            return self::SUCCESS;
        }

        $tenant->update(['is_active' => (bool) $this->option('activate')]);

        $this->info("{$tenant->name} ahora está " . ($tenant->is_active ? 'ACTIVO' : 'SUSPENDIDO') . '.');

        return self::SUCCESS;
    }
}
