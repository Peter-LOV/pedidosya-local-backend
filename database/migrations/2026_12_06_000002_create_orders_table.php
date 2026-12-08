<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();            // cliente
            $table->foreignId('courier_id')->nullable()->constrained('users')->nullOnDelete(); // repartidor
            $table->foreignId('address_id')->nullable()->constrained()->nullOnDelete();

            $table->string('code', 20);
            $table->string('status', 20)->default('pendiente');

            $table->decimal('subtotal', 10, 2);
            $table->decimal('delivery_fee', 10, 2)->default(0);
            $table->decimal('total', 10, 2);

            // Copia (snapshot) de la dirección: si el cliente la edita después, el pedido no cambia
            $table->string('delivery_address', 500);
            $table->string('delivery_phone', 30)->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'user_id']);
            $table->index(['tenant_id', 'courier_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
