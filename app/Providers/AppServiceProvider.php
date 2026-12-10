<?php

namespace App\Providers;

use App\Http\Middleware\ServerTiming;
use App\Payments\FakePaymentGateway;
use App\Payments\PaymentGateway;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Service Container: qué implementación se inyecta para cada contrato.
     */
    public function register(): void
    {
        // Inversión de dependencias: PaymentService pide PaymentGateway, no una clase concreta.
        $this->app->singleton(PaymentGateway::class, FakePaymentGateway::class);
    }

    public function boot(): void
    {
        $this->configureTenancyForPostgres();
        $this->configureQueueTenancy();
        $this->configureLatencyObservability();
    }

    /**
     * Cada vez que se crea (o recrea) una conexión a PostgreSQL se le aplica el
     * tenant vigente. Con conexiones persistentes (DB_PERSISTENT=true) esto
     * también limpia cualquier valor que haya dejado una petición anterior.
     *
     * La conexión de Laravel es perezosa: crear el objeto NO abre el socket.
     * Por eso el set_config se aplica justo ANTES de la primera consulta real
     * (beforeExecuting) y no al crear el objeto. Así el arranque, los comandos
     * sin base de datos (package:discover en el docker build) y /health no
     * abren conexiones innecesarias.
     */
    private function configureTenancyForPostgres(): void
    {
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) {
            $connection = $event->connection;
            $pending = true;

            $connection->beforeExecuting(function () use ($connection, &$pending) {
                if ($pending) {
                    $pending = false;
                    Tenancy::applyToConnection($connection);
                }
            });
        });
    }

    /**
     * Los workers procesan jobs de distintos negocios en el mismo proceso:
     * antes y después de cada job se borra el contexto de tenant.
     *
     * Con la cola "sync" el job corre DENTRO de la petición HTTP: ahí no se toca
     * el contexto (borrarlo dejaría al resto de la petición sin tenant). Los jobs
     * usan Tenancy::run(), que restaura el contexto anterior al terminar.
     */
    private function configureQueueTenancy(): void
    {
        Queue::before(function (JobProcessing $event) {
            if ($event->connectionName !== 'sync') {
                Tenancy::forget();
            }
        });

        Queue::after(function (JobProcessed $event) {
            if ($event->connectionName !== 'sync') {
                Tenancy::forget();
            }
        });
    }

    /**
     * Visibilidad de la latencia:
     *  - consultas SQL lentas → warning en el log con el tiempo y el SQL,
     *  - carga diferida (lazy loading) en desarrollo → warning: suele ser un N+1.
     */
    private function configureLatencyObservability(): void
    {
        $threshold = (int) config('orders.slow_query_ms', 200);

        // Event::listen y NO DB::listen: DB::listen crea la conexión al arrancar.
        Event::listen(QueryExecuted::class, function (QueryExecuted $query) use ($threshold) {
            ServerTiming::recordQuery($query->time);

            if ($query->time >= $threshold) {
                Log::warning('db.slow_query', [
                    'ms' => $query->time,
                    'sql' => $query->sql,
                    'tenant_id' => Tenancy::idOrNull(),
                ]);
            }
        });

        if (! $this->app->isProduction()) {
            Model::preventLazyLoading();
            Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation) {
                Log::warning('eloquent.lazy_loading', [
                    'model' => $model::class,
                    'relation' => $relation,
                ]);
            });
        }
    }
}