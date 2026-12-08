<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Costo de envío fijo (por pedido)
    |--------------------------------------------------------------------------
    | Se suma al subtotal al crear el pedido. Cámbialo con ORDER_DELIVERY_FEE
    | en el .env (ej. ORDER_DELIVERY_FEE=1.50). Por defecto 0.
    */
    'delivery_fee' => (float) env('ORDER_DELIVERY_FEE', 0),

];
