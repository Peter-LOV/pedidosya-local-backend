<?php

namespace App\Http\Middleware;

use App\Support\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mide la latencia de cada petición de la API.
 *
 * Agrega a la respuesta:
 *   X-Response-Time: 12.4ms
 *   Server-Timing: app;dur=12.4, db;dur=3.1;desc="4 queries", boot;dur=8.0
 *
 * "boot" es el tiempo desde que PHP empezó hasta que la petición llegó aquí:
 * permite VER el costo del arranque en frío (sin OPcache / sin config:cache)
 * comparado con una instancia ya caliente. Las DevTools del navegador muestran
 * Server-Timing en la pestaña Network → Timing.
 *
 * Las peticiones que superan SLOW_REQUEST_MS se registran como warning.
 */
class ServerTiming
{
    /** Acumuladores de la petición en curso (los alimenta un único DB::listen en AppServiceProvider) */
    public static float $dbMs = 0.0;

    public static int $queries = 0;

    public static function recordQuery(float $ms): void
    {
        self::$dbMs += $ms;
        self::$queries++;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $start = microtime(true);
        $bootMs = defined('LARAVEL_START') ? ($start - LARAVEL_START) * 1000 : null;

        self::$dbMs = 0.0;
        self::$queries = 0;

        $response = $next($request);

        $dbMs = self::$dbMs;
        $queries = self::$queries;

        $appMs = (microtime(true) - $start) * 1000;

        $timing = sprintf('app;dur=%.1f, db;dur=%.1f;desc="%d queries"', $appMs, $dbMs, $queries);

        if ($bootMs !== null) {
            $timing .= sprintf(', boot;dur=%.1f', $bootMs);
        }

        $response->headers->set('Server-Timing', $timing);
        $response->headers->set('X-Response-Time', sprintf('%.1fms', $appMs));

        if ($appMs >= (int) config('orders.slow_request_ms', 500)) {
            Log::warning('http.slow_request', [
                'method' => $request->method(),
                'path' => $request->path(),
                'status' => $response->getStatusCode(),
                'ms' => round($appMs, 1),
                'db_ms' => round($dbMs, 1),
                'queries' => $queries,
                'tenant_id' => Tenancy::idOrNull(),
            ]);
        }

        return $response;
    }
}
