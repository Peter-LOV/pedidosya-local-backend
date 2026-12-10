<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'service' => 'PedidosYa Local API',
    'docs' => url('/docs'),
    'health' => url('/api/v1/health/ready'),
]));

// Documentación viva (OpenAPI 3 + Swagger UI)
Route::view('/docs', 'docs.swagger');
Route::get('/docs/openapi.yaml', fn () => response(file_get_contents(base_path('docs/openapi.yaml')), 200, [
    'Content-Type' => 'application/yaml; charset=UTF-8',
    'Cache-Control' => 'public, max-age=300',
]));
