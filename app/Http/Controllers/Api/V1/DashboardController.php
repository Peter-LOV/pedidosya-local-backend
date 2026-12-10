<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use App\Support\Tenancy;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    /**
     * GET /dashboard  (solo admin)
     * Métricas del negocio actual; cacheadas y calculadas con SQL de PostgreSQL.
     */
    public function __invoke(DashboardService $dashboard): JsonResponse
    {
        return response()->json([
            'data' => $dashboard->forTenant(Tenancy::id()),
        ]);
    }
}
