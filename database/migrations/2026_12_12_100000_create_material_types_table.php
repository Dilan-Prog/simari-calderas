<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rediseño SAP de Productos: catálogo «Tipo de material» (estilo SAP) con los 7 tipos estándar.
     * Los estándar solo permiten editar la descripción y no se borran (lo cuida la UI/controlador).
     */
    public function up(): void
    {
        Schema::create('material_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 6)->unique();
            $table->string('name', 60)->unique();
            $table->string('description', 255)->nullable();
            $table->boolean('is_standard')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        $rows = [
            ['FERT', 'Producto terminado', 'Equipos y productos que se venden tal cual; usan todas las pestañas.'],
            ['ERSA', 'Refacción', 'Partes de repuesto; las especificaciones son opcionales.'],
            ['ROH', 'Materia prima', 'Insumos para producción; las especificaciones son opcionales.'],
            ['QUIM', 'Químico', 'Químicos (lleva hoja de seguridad en Documentación); especificaciones opcionales.'],
            ['HIBE', 'Consumible', 'Material de consumo; las especificaciones son opcionales.'],
            ['DIEN', 'Servicio', 'Servicios: no llevan existencia ni especificaciones.'],
            ['RENT', 'Equipo en renta', 'Equipos que se rentan; inventario por número de serie y especificaciones obligatorias.'],
        ];
        foreach ($rows as [$code, $name, $description]) {
            DB::table('material_types')->insert([
                'code' => $code,
                'name' => $name,
                'description' => $description,
                'is_standard' => true,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('material_types');
    }
};
