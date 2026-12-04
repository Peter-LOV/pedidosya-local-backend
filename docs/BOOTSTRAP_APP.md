# Cómo registrar el TenantMiddleware en Laravel 11

En Laravel 11 el archivo `bootstrap/app.php` reemplaza al antiguo `Http/Kernel.php`.

Agrega el alias del middleware de la siguiente forma:

```php
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Alias de middlewares personalizados
        $middleware->alias([
            'tenant' => \App\Http\Middleware\TenantMiddleware::class,
        ]);

        // (Opcional) Aplicar el middleware de tenant a todas las rutas API
        // $middleware->api(append: [
        //     \App\Http\Middleware\TenantMiddleware::class,
        // ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
```

**Importante:**  
El middleware `tenant` debe ir **después** del middleware de autenticación (`auth:sanctum` o el que uses en el Sprint 2).
