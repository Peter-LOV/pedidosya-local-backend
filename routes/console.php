<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Tareas programadas (php artisan schedule:work  /  contenedor "scheduler")
|--------------------------------------------------------------------------
*/

// Cancela pedidos sin pagar y repone su stock
Schedule::command('orders:expire-unpaid')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Limpia jobs fallidos antiguos y el registro de lotes
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('queue:prune-batches --hours=48')->daily();
