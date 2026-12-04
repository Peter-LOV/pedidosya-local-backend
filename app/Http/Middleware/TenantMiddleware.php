<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * TenantMiddleware
 *
 * Middleware responsable de identificar y establecer el tenant actual
 * en el contenedor de servicios de Laravel.
 *
 * Estrategias de identificación de tenant (en orden de prioridad):
 * 1. Usuario autenticado → usa su tenant_id
 * 2. Header X-Tenant (slug o id) → útil para APIs públicas o futuras expansiones
 * 3. Subdominio (preparado para el futuro)
 *
 * Una vez identificado, se hace bind de 'currentTenant' para que
 * el TenantScope y el trait BelongsToTenant puedan usarlo.
 */
class TenantMiddleware
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = null;

        // 1. Si hay usuario autenticado, usamos su tenant
        if (auth()->check() && auth()->user()->tenant_id) {
            $tenant = Tenant::find(auth()->user()->tenant_id);
        }

        // 2. Fallback: Header X-Tenant (slug o id)
        if (!$tenant && $request->hasHeader('X-Tenant')) {
            $identifier = $request->header('X-Tenant');

            $tenant = Tenant::query()
                ->where('slug', $identifier)
                ->orWhere('id', $identifier)
                ->first();
        }

        // Si encontramos un tenant válido y activo, lo inyectamos
        if ($tenant && $tenant->is_active) {
            app()->instance('currentTenant', $tenant);

            // Opcional: compartir con las vistas (si en el futuro hay Blade)
            // view()->share('currentTenant', $tenant);
        }

        return $next($request);
    }
}
