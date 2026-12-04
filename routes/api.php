<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - Sprint 1
|--------------------------------------------------------------------------
|
| En este sprint solo dejamos una ruta de prueba para verificar
| que el middleware de tenant funciona correctamente.
|
| A partir del Sprint 2 se agregarán las rutas de autenticación.
|
*/

Route::middleware(['auth:sanctum', 'tenant'])->get('/user', function (Request $request) {
    return [
        'user' => $request->user(),
        'tenant' => app()->bound('currentTenant') ? app('currentTenant') : null,
    ];
});

// Ruta de salud (sin autenticación)
Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'sprint' => 1,
        'message' => 'PedidosYa Local - Fundación & Multitenancy',
    ]);
});
