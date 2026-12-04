<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migración: create_tenants_table
 *
 * Tabla central de la arquitectura multitenant.
 * Cada registro representa un negocio / restaurante independiente.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');                          // Nombre comercial
            $table->string('slug')->unique();                // Identificador amigable (pizza-roma)
            $table->string('domain')->nullable()->unique();  // Dominio personalizado (futuro)
            $table->boolean('is_active')->default(true);     // Permite suspender tenants
            $table->timestamps();
            $table->softDeletes();                           // Soft delete para no perder datos
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
