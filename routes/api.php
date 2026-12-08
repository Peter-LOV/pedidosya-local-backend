<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\TenantController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - Sprint 3 (Catálogo de productos)
|--------------------------------------------------------------------------
| Acumulativo: incluye Sprint 1 (health), Sprint 2 (auth, usuarios) y Sprint 3.
| TenantMiddleware corre en TODO el grupo api (ver bootstrap/app.php).
*/

// Salud (Sprint 1)
Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'message' => 'PedidosYa Local - API en línea',
]));

Route::prefix('v1')->group(function () {

    Route::get('/health', fn () => response()->json(['status' => 'ok', 'version' => 'v1']));

    // ---------------- Sprint 2: públicas ----------------
    Route::post('/tenants/register', [TenantController::class, 'register'])
        ->middleware('throttle:5,1');

    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('throttle:20,1');

        Route::middleware('auth:api')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/me', [AuthController::class, 'me']);
        });
    });

    // ---------------- Protegidas (cualquier rol del tenant) ----------------
    Route::middleware('auth:api')->group(function () {
        Route::get('/tenant', [TenantController::class, 'show']);

        // Sprint 3: lectura del catálogo (los no-admin solo ven lo activo)
        Route::get('/categories', [CategoryController::class, 'index']);
        Route::get('/categories/{category}', [CategoryController::class, 'show']);
        Route::get('/products', [ProductController::class, 'index']);
        Route::get('/products/{product}', [ProductController::class, 'show']);

        // ---------------- Solo administrador del tenant ----------------
        Route::middleware('role:admin')->group(function () {
            // Sprint 2: usuarios
            Route::apiResource('users', UserController::class)->except(['destroy']);

            // Sprint 3: escritura del catálogo
            Route::post('/categories', [CategoryController::class, 'store']);
            Route::match(['put', 'patch'], '/categories/{category}', [CategoryController::class, 'update']);
            Route::patch('/categories/{category}/toggle', [CategoryController::class, 'toggle']);
            Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);

            Route::post('/products', [ProductController::class, 'store']);
            Route::match(['put', 'patch'], '/products/{product}', [ProductController::class, 'update']);
            Route::patch('/products/{product}/toggle', [ProductController::class, 'toggle']);
            Route::delete('/products/{product}', [ProductController::class, 'destroy']);
        });
    });
});
