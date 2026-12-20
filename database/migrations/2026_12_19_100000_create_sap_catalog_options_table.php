<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogos editables de las lupas F4 (19 dic 2026): las listas que eran fijas en el código (régimen fiscal,
 * uso del CFDI, método y forma de pago SAT, retención de ISR, paquetería y método de envío) pasan a esta tabla
 * para crearlas, editarlas, desactivarlas y eliminarlas desde la ayuda F4 de Cotizaciones y Finanzas.
 * Las opciones estándar se siembran solas la primera vez que se lee cada catálogo (App\Support\SapCatalog).
 * Solo agrega una tabla: no toca columnas existentes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sap_catalog_options')) {
            return;
        }
        Schema::create('sap_catalog_options', function (Blueprint $table) {
            $table->id();
            $table->string('catalog', 40);
            $table->string('code', 40);
            $table->string('name', 191);
            $table->string('description', 255)->nullable();
            $table->boolean('is_standard')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['catalog', 'code']);
            $table->index(['catalog', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sap_catalog_options');
    }
};
