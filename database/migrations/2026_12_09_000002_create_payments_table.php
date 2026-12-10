<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pagos del pedido (paso "Pagado" del flujo del negocio).
 *
 * Un pedido puede tener varios intentos (p. ej. una tarjeta rechazada y luego
 * otra aprobada), pero solo UN pago vigente: lo garantiza el índice único
 * parcial de la migración 2026_12_09_000005.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // quién pagó

            $table->string('method', 20);                 // tarjeta | transferencia | efectivo
            $table->string('status', 20);                 // procesando | aprobado | rechazado | reembolso_pendiente | reembolsado
            $table->decimal('amount', 10, 2);
            $table->char('currency', 3)->default('USD');

            $table->string('provider_reference', 100)->nullable(); // id de la pasarela
            $table->string('failure_reason', 255)->nullable();
            $table->jsonb('meta')->nullable();                     // datos no sensibles (últimos 4 dígitos, etc.)

            $table->timestamp('processed_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'order_id']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable();
            $table->string('invoice_path', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['paid_at', 'invoice_path']);
        });

        Schema::dropIfExists('payments');
    }
};
