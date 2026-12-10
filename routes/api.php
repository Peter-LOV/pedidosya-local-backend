<?php

use App\Http\Controllers\Api\V1\AddressController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\OrderStatusController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\TagController;
use App\Http\Controllers\Api\V1\TenantController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API REST v1 — PedidosYa Local (PostgreSQL)
|--------------------------------------------------------------------------
| Grupo "api" (bootstrap/app.php): ServerTiming → TenantMiddleware → ruta.
|   auth:api  = Seguridad capa 1 (¿quién eres?, JWT)
|   role:...  = Autorización RBAC (¿qué puedes hacer?, 403)
|   TenantScope + RLS = aislamiento de datos (404 si no es tuyo)
| Documentación interactiva: GET /docs
*/

// Ids numéricos: evita errores de tipo en PostgreSQL ("invalid input syntax for bigint")
Route::pattern('order', '[0-9]+');
Route::pattern('address', '[0-9]+');
Route::pattern('product', '[0-9]+');
Route::pattern('category', '[0-9]+');
Route::pattern('tag', '[0-9]+');
Route::pattern('user', '[0-9]+');

// Liveness (no toca la base de datos)
Route::get('/health', [HealthController::class, 'live']);

Route::prefix('v1')->group(function () {

    Route::get('/health', [HealthController::class, 'live']);
    Route::get('/health/ready', [HealthController::class, 'ready']); // readiness: PostgreSQL + caché + cola

    // ---------------- Públicas ----------------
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

        // Catálogo (los no-admin solo ven lo activo)
        Route::get('/categories', [CategoryController::class, 'index']);
        Route::get('/categories/{category}', [CategoryController::class, 'show']);
        Route::get('/products', [ProductController::class, 'index']);
        Route::get('/products/{product}', [ProductController::class, 'show']);
        Route::get('/tags', [TagController::class, 'index']);

        // Pedidos: la visibilidad por rol se aplica en el controlador (Order::visibleTo)
        Route::get('/orders', [OrderController::class, 'index']);
        Route::get('/orders/{order}', [OrderController::class, 'show']);
        Route::get('/orders/{order}/history', [OrderStatusController::class, 'history']);
        Route::get('/orders/{order}/payments', [PaymentController::class, 'index']);
        Route::get('/orders/{order}/invoice', [InvoiceController::class, 'show']);

        // "Avanzar flujo" genérico — las reglas de rol las aplica OrderStateMachine
        Route::put('/orders/{order}/status', [OrderStatusController::class, 'update']);
        Route::patch('/orders/{order}/cancel', [OrderStatusController::class, 'cancel']);

        // Notificaciones del usuario (las genera el worker de colas)
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::patch('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
        Route::patch('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->whereUuid('id');

        // Cobro: cliente dueño del pedido, o admin registrando el pago en caja
        Route::post('/orders/{order}/pay', [PaymentController::class, 'pay'])
            ->middleware(['role:cliente,admin', 'throttle:10,1']);

        // Cocina (y admin)
        Route::middleware('role:admin,cocina')->group(function () {
            Route::patch('/orders/{order}/confirm', [OrderStatusController::class, 'confirm']);
            Route::patch('/orders/{order}/preparing', [OrderStatusController::class, 'preparing']);
            Route::patch('/orders/{order}/ready', [OrderStatusController::class, 'ready']);
        });

        // Reparto (y admin)
        Route::middleware('role:admin,repartidor')->group(function () {
            Route::patch('/orders/{order}/on-the-way', [OrderStatusController::class, 'onTheWay']);
            Route::patch('/orders/{order}/delivered', [OrderStatusController::class, 'delivered']);
        });

        // ---------------- Solo cliente ----------------
        Route::middleware('role:cliente')->group(function () {
            Route::get('/addresses', [AddressController::class, 'index']);
            Route::post('/addresses', [AddressController::class, 'store']);
            Route::get('/addresses/{address}', [AddressController::class, 'show']);
            Route::match(['put', 'patch'], '/addresses/{address}', [AddressController::class, 'update']);
            Route::delete('/addresses/{address}', [AddressController::class, 'destroy']);

            Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:30,1');
        });

        // ---------------- Solo administrador del tenant ----------------
        Route::middleware('role:admin')->group(function () {
            Route::patch('/tenant', [TenantController::class, 'update']);
            Route::get('/dashboard', DashboardController::class);

            Route::apiResource('users', UserController::class)->except(['destroy']);

            Route::post('/categories', [CategoryController::class, 'store']);
            Route::match(['put', 'patch'], '/categories/{category}', [CategoryController::class, 'update']);
            Route::patch('/categories/{category}/toggle', [CategoryController::class, 'toggle']);
            Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);

            Route::post('/products', [ProductController::class, 'store']);
            Route::match(['put', 'patch'], '/products/{product}', [ProductController::class, 'update']);
            Route::patch('/products/{product}/toggle', [ProductController::class, 'toggle']);
            Route::delete('/products/{product}', [ProductController::class, 'destroy']);

            Route::post('/tags', [TagController::class, 'store']);
            Route::delete('/tags/{tag}', [TagController::class, 'destroy']);
        });
    });
});
