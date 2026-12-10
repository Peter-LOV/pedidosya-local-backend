<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Integridad referencial delegada a PostgreSQL" + "tipado matemático estricto".
 *
 * Reglas que la base de datos hace cumplir aunque un bug (o un SQL manual)
 * intente saltárselas:
 *   - CHECK de dominios: estados, roles y métodos válidos.
 *   - CHECK aritméticos: precios y cantidades no negativos, total = subtotal + envío.
 *   - Índices ÚNICOS PARCIALES: una sola dirección predeterminada por cliente y
 *     un solo pago vigente por pedido (evita cobros dobles por doble clic).
 *   - Índice parcial de pedidos pendientes (lo usa orders:expire-unpaid).
 *
 * Nota de rendimiento (comprobada con EXPLAIN): con Row Level Security activo,
 * PostgreSQL NO puede usar un índice GIN trigram para ILIKE, porque ese operador
 * no es "leakproof" y debe evaluarse después de la política. Por eso no se crea:
 * la búsqueda del catálogo se apoya en el índice B-tree (tenant_id, is_active),
 * que sí se usa porque la igualdad de bigint es leakproof.
 *
 * Los valores se escriben literalmente (no se leen de los Enum de PHP) porque
 * una migración debe ser una foto inmutable del esquema en ese momento.
 */
return new class extends Migration
{
    private const ORDER_STATUSES = "'pendiente','pagado','confirmado','en_preparacion','listo','en_camino','entregado','cancelado'";
    private const ROLES = "'admin','cocina','repartidor','cliente'";
    private const PAYMENT_STATUSES = "'procesando','aprobado','rechazado','reembolso_pendiente','reembolsado'";
    private const PAYMENT_METHODS = "'tarjeta','transferencia','efectivo'";

    public function up(): void
    {
        $statements = [
            // ---------- Dominios ----------
            'ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN (' . self::ROLES . '))',
            'ALTER TABLE orders ADD CONSTRAINT orders_status_check CHECK (status IN (' . self::ORDER_STATUSES . '))',
            'ALTER TABLE order_status_histories ADD CONSTRAINT osh_to_status_check CHECK (to_status IN (' . self::ORDER_STATUSES . '))',
            'ALTER TABLE order_status_histories ADD CONSTRAINT osh_from_status_check CHECK (from_status IS NULL OR from_status IN (' . self::ORDER_STATUSES . '))',
            'ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN (' . self::PAYMENT_STATUSES . '))',
            'ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (method IN (' . self::PAYMENT_METHODS . '))',

            // ---------- Aritmética del negocio ----------
            'ALTER TABLE products ADD CONSTRAINT products_price_check CHECK (price >= 0)',
            'ALTER TABLE products ADD CONSTRAINT products_stock_check CHECK (stock IS NULL OR stock >= 0)',
            'ALTER TABLE order_items ADD CONSTRAINT order_items_quantity_check CHECK (quantity > 0)',
            'ALTER TABLE order_items ADD CONSTRAINT order_items_amounts_check CHECK (unit_price >= 0 AND line_total = unit_price * quantity)',
            'ALTER TABLE orders ADD CONSTRAINT orders_amounts_check CHECK (subtotal >= 0 AND delivery_fee >= 0 AND total = subtotal + delivery_fee)',
            'ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount > 0)',

            // ---------- Índices únicos parciales ----------
            'CREATE UNIQUE INDEX addresses_one_default_per_user ON addresses (user_id) WHERE is_default',
            "CREATE UNIQUE INDEX payments_one_active_per_order ON payments (order_id) WHERE status IN ('procesando','aprobado','reembolso_pendiente','reembolsado')",

            // ---------- Rendimiento ----------
            "CREATE INDEX orders_pending_created_idx ON orders (created_at) WHERE status = 'pendiente'",
            'CREATE INDEX orders_tenant_created_idx ON orders (tenant_id, created_at DESC)',
        ];

        foreach ($statements as $sql) {
            DB::statement($sql);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP INDEX IF EXISTS orders_tenant_created_idx',
            'DROP INDEX IF EXISTS orders_pending_created_idx',
            'DROP INDEX IF EXISTS payments_one_active_per_order',
            'DROP INDEX IF EXISTS addresses_one_default_per_user',

            'ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_amount_check',
            'ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_amounts_check',
            'ALTER TABLE order_items DROP CONSTRAINT IF EXISTS order_items_amounts_check',
            'ALTER TABLE order_items DROP CONSTRAINT IF EXISTS order_items_quantity_check',
            'ALTER TABLE products DROP CONSTRAINT IF EXISTS products_stock_check',
            'ALTER TABLE products DROP CONSTRAINT IF EXISTS products_price_check',

            'ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_method_check',
            'ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_status_check',
            'ALTER TABLE order_status_histories DROP CONSTRAINT IF EXISTS osh_from_status_check',
            'ALTER TABLE order_status_histories DROP CONSTRAINT IF EXISTS osh_to_status_check',
            'ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_status_check',
            'ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check',
        ];

        foreach ($statements as $sql) {
            DB::statement($sql);
        }
    }
};
