<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\TenantController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - Sprint 2 (Autenticación & Autorización)
|--------------------------------------------------------------------------
| TenantMiddleware ya corre en TODO el grupo api (ver bootstrap/app.php).
| - Rutas públicas: requieren header X-Tenant (slug) para saber el negocio.
| - Rutas protegidas: auth:api (JWT) y, si aplica, role:...
*/

// Salud (Sprint 1, se mantiene)
Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'message' => 'PedidosYa Local - API en línea',
]));

Route::prefix('v1')->group(function () {

    Route::get('/health', fn () => response()->json(['status' => 'ok', 'version' => 'v1']));

    // Alta de un negocio nuevo + admin (público)
    Route::post('/tenants/register', [TenantController::class, 'register'])
        ->middleware('throttle:5,1');

    // Autenticación
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('throttle:20,1');

        Route::middleware('auth:api')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/me', [AuthController::class, 'me']);
        });
    });

    // Rutas protegidas (cualquier rol autenticado del tenant)
    Route::middleware('auth:api')->group(function () {
        Route::get('/tenant', [TenantController::class, 'show']);

        // Solo administrador del tenant
        Route::middleware('role:admin')->group(function () {
            Route::apiResource('users', UserController::class)->except(['destroy']);
        });
    });
});
