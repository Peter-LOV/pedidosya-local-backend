<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * Sondas de salud separadas, clave para manejar el arranque:
 *
 *  - LIVENESS  (/api/health, /api/v1/health): "el proceso PHP responde".
 *    No toca la BD: si PostgreSQL está lento al arrancar, el orquestador
 *    no reinicia el contenedor por error.
 *
 *  - READINESS (/api/v1/health/ready): "puedo atender tráfico real".
 *    Verifica PostgreSQL, caché y cola, e informa la latencia de cada una.
 *    El balanceador solo envía tráfico cuando responde 200.
 */
class HealthController extends Controller
{
    public function live(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'service' => 'PedidosYa Local API',
            'version' => 'v1',
        ]);
    }

    public function ready(): JsonResponse
    {
        $checks = [
            'database' => $this->check(function () {
                $row = DB::selectOne('select version() as version, current_setting(\'server_version_num\') as num');

                return ['engine' => 'PostgreSQL ' . explode(' ', $row->version)[1]];
            }),
            'cache' => $this->check(function () {
                Cache::put('health:ping', 'pong', 10);

                return ['store' => config('cache.default'), 'ok' => Cache::get('health:ping') === 'pong'];
            }),
            'queue' => $this->check(fn () => [
                'connection' => config('queue.default'),
                'pending_jobs' => Queue::size(),
            ]),
        ];

        $healthy = collect($checks)->every(fn ($c) => $c['status'] === 'ok');

        return response()->json([
            'status' => $healthy ? 'ready' : 'degraded',
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }

    private function check(callable $probe): array
    {
        $start = microtime(true);

        try {
            $details = $probe();
            $status = 'ok';
        } catch (Throwable $e) {
            $details = ['error' => class_basename($e) . ': ' . $e->getMessage()];
            $status = 'fail';
        }

        return ['status' => $status, 'ms' => round((microtime(true) - $start) * 1000, 1), ...$details];
    }
}
