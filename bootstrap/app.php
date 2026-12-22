<?php

use App\Exceptions\TenantNotResolvedException;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\ServerTiming;
use App\Http\Middleware\TenantMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        /*
         * ARQUITECTURA MULTITENANT
         * TenantMiddleware va en PREPEND del grupo "api": así corre SIEMPRE antes
         * de auth:api y del route model binding, y el TenantScope ya tiene
         * contexto cuando Laravel carga al usuario autenticado.
         */
        $middleware->api(prepend: [
            ServerTiming::class,     // mide latencia total, de BD y de arranque (Server-Timing)
            TenantMiddleware::class,
        ]);

        /*
         * Sprint 7: la API vive detrás de Nginx (contenedor frontend). Se confía en
         * sus cabeceras X-Forwarded-* para conocer la IP real del cliente (rate
         * limiting por usuario y logs) y el esquema/host originales. Es seguro
         * porque PHP-FPM no publica puertos: solo Nginx puede hablar con él.
         */
        $middleware->trustProxies(at: '*');

        // Alias para RBAC:  ->middleware('role:admin,cocina')
        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Toda la API responde JSON (aunque el cliente no envíe Accept: application/json)
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );

        // Consulta sin contexto de tenant => 400 en lugar de 500
        $exceptions->render(function (TenantNotResolvedException $e, Request $request) {
            return response()->json(['message' => $e->getMessage()], 400);
        });
    })->create();
