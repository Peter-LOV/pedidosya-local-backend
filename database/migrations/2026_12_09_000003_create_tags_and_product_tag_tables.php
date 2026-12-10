<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Relación Muchos a Muchos (N:M) resuelta con tabla puente.
 *
 *   products  N ──< product_tag >── N  tags
 *
 * Etiquetas del menú por negocio: "vegano", "picante", "sin gluten"...
 * La tabla puente también lleva tenant_id para que Row Level Security la
 * proteja igual que al resto de tablas del negocio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->string('slug', 60);
            $table->timestamps();

            $table->unique(['tenant_id', 'slug']);
        });

        Schema::create('product_tag', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();

            $table->primary(['product_id', 'tag_id']);
            $table->index(['tenant_id', 'tag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_tag');
        Schema::dropIfExists('tags');
    }
};
