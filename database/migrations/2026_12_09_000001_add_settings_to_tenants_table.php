<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RF-01.4 Configuración del negocio.
 *
 * Los datos que cambian poco y no se filtran (horarios, zona de cobertura,
 * costo de envío propio) se guardan en una columna JSONB: PostgreSQL la
 * valida como JSON, la almacena en binario y permite consultarla con -> y ->>.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('phone', 30)->nullable();
            $table->string('logo_url', 500)->nullable();
            $table->jsonb('settings')->default(new Expression("'{}'::jsonb"));
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['phone', 'logo_url', 'settings']);
        });
    }
};
