<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Tenancy;
use App\Support\TenantResolver;
use Closure;
use Illuminate\Http\Request;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Symfony\Component\HttpFoundation\Response;

/**
 * TenantMiddleware (Sprint 2)
 *
 * Se registra en el grupo "api" con PREPEND en bootstrap/app.php, de modo que
 * SIEMPRE corre antes de la autenticación (auth:api) y del route model binding.
 * Así el TenantScope ya tiene contexto cuando Laravel carga al usuario o
 * resuelve {product}, {user}, etc.
 *
 * Fuentes del tenant (en orden de prioridad):
 *  1. Claim tenant_id del JWT (Authorization: Bearer ...).
 *  2. Header X-Tenant (slug o id numérico). Necesario en login/registro,
 *     donde todavía no existe token.
 *
 * Si llegan ambos y no coinciden, se responde 403 (evita usar un token de un
 * negocio contra otro).
 *
 * Sprint 6:
 *  - El tenant se resuelve con TenantResolver (caché Redis) → sin consulta a
 *    PostgreSQL en cada petición (latencia).
 *  - Tenancy::set() también fija app.current_tenant en la sesión de PostgreSQL,
 *    activando las políticas de Row Level Security (segunda capa).
 */
class TenantMiddleware
{
    public function __construct(private readonly TenantResolver $tenants)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        // Evita contextos "pegados" (tests, Octane, colas en el mismo proceso).
        Tenancy::forget();

        // El guard JWT conserva el token de la petición anterior si el proceso se reutiliza
        // (tests, Octane, workers). Se descarta para que lo relea del request actual.
        $this->resetGuardToken();

        $header = $request->header('X-Tenant');
        $tokenTenantId = $this->tenantIdFromToken($request);

        $tenant = null;

        if ($tokenTenantId !== null) {
            $tenant = $this->tenants->byId($tokenTenantId);

            if ($tenant && $header !== null && ! $this->matches($tenant, $header)) {
                return response()->json([
                    'message' => 'El token no pertenece al negocio indicado en X-Tenant.',
                ], 403);
            }
        } elseif ($header !== null && $header !== '') {
            $tenant = $this->tenants->byIdentifier($header);

            if (! $tenant) {
                return response()->json(['message' => 'Negocio no encontrado.'], 404);
            }
        }

        if ($tenant) {
            if (! $tenant->is_active) {
                return response()->json(['message' => 'Este negocio está suspendido.'], 403);
            }

            Tenancy::set($tenant);
        }

        return $next($request);
    }

    /**
     * Limpia el contexto al terminar la petición.
     */
    public function terminate(Request $request, Response $response): void
    {
        Tenancy::forget();
    }

    private function resetGuardToken(): void
    {
        try {
            auth('api')->unsetToken();
        } catch (\Throwable $e) {
            // Si el guard no expone el método no hay nada que reiniciar.
        }
    }

    private function matches(Tenant $tenant, string $identifier): bool
    {
        return ctype_digit($identifier)
            ? $tenant->id === (int) $identifier
            : $tenant->slug === $identifier;
    }

    /**
     * Lee el claim tenant_id del token sin consultar la base de datos.
     */
    private function tenantIdFromToken(Request $request): ?int
    {
        $token = $request->bearerToken();

        if (! $token) {
            // Evita reutilizar un token de una petición anterior (tests / Octane).
            JWTAuth::unsetToken();

            return null;
        }

        try {
            $value = JWTAuth::setToken($token)->getPayload()->get('tenant_id');

            return $value !== null ? (int) $value : null;
        } catch (JWTException $e) {
            // Solo en /refresh aceptamos un token expirado para saber el tenant.
            // La firma se valida después dentro de auth('api')->refresh().
            if ($request->is('api/v1/auth/refresh')) {
                return $this->unverifiedTenantId($token);
            }

            return null;
        }
    }

    private function unverifiedTenantId(string $token): ?int
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            return null;
        }

        $json = base64_decode(strtr($parts[1], '-_', '+/'), true);
        $data = $json ? json_decode($json, true) : null;

        return is_array($data) && isset($data['tenant_id']) ? (int) $data['tenant_id'] : null;
    }
}
