<?php

use App\Http\Controllers\Api\V1\AddressController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\TenantController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - Sprint 4 (Núcleo de pedidos)
|--------------------------------------------------------------------------
| Acumulativo: Sprint 1 (health) + Sprint 2 (auth, usuarios) + Sprint 3
| (catálogo) + Sprint 4 (direcciones y pedidos).
| TenantMiddleware corre en TODO el grupo api (ver bootstrap/app.php).
*/

// Los ids de pedido y dirección siempre son numéricos
Route::pattern('order', '[0-9]+');
Route::pattern('address', '[0-9]+');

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

        // Sprint 4: pedidos (la visibilidad por rol se aplica dentro del controlador)
        Route::get('/orders', [OrderController::class, 'index']);
        Route::get('/orders/{order}', [OrderController::class, 'show']);

        // ---------------- Solo cliente ----------------
        Route::middleware('role:cliente')->group(function () {
            // Sprint 4: libreta de direcciones
            Route::get('/addresses', [AddressController::class, 'index']);
            Route::post('/addresses', [AddressController::class, 'store']);
            Route::get('/addresses/{address}', [AddressController::class, 'show']);
            Route::match(['put', 'patch'], '/addresses/{address}', [AddressController::class, 'update']);
            Route::delete('/addresses/{address}', [AddressController::class, 'destroy']);

            // Sprint 4: crear pedido
            Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:30,1');
        });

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
