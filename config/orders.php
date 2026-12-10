<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Costo de envío por defecto (por pedido)
    |--------------------------------------------------------------------------
    | Se suma al subtotal al crear el pedido. Cada negocio puede definir el suyo
    | en tenants.settings->delivery_fee (PATCH /api/v1/tenant). Si no lo define,
    | se usa ORDER_DELIVERY_FEE del .env. Por defecto 0.
    */
    'delivery_fee' => (float) env('ORDER_DELIVERY_FEE', 0),

    /*
    |--------------------------------------------------------------------------
    | Pedidos sin pagar
    |--------------------------------------------------------------------------
    | Minutos que un pedido puede quedar "pendiente" (sin pago) antes de que el
    | comando programado orders:expire-unpaid lo cancele y reponga el stock.
    */
    'unpaid_ttl_minutes' => (int) env('ORDER_UNPAID_TTL', 30),

    /*
    |--------------------------------------------------------------------------
    | Dashboard
    |--------------------------------------------------------------------------
    | Segundos que se cachean las métricas por tenant. Se invalidan solas al
    | crear o cambiar de estado un pedido.
    */
    'dashboard_cache_ttl' => (int) env('DASHBOARD_CACHE_TTL', 60),

    /*
    |--------------------------------------------------------------------------
    | Latencia / observabilidad
    |--------------------------------------------------------------------------
    | Las consultas SQL y las peticiones HTTP más lentas que estos umbrales se
    | registran en el log como advertencia (canal por defecto).
    */
    'slow_query_ms' => (int) env('DB_SLOW_QUERY_MS', 200),
    'slow_request_ms' => (int) env('SLOW_REQUEST_MS', 500),

];
