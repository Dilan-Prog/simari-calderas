<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Origen de la cotización (pestaña Seguimiento de Cotizaciones v2, ayuda F4 con Crear / Editar / Eliminar /
 * Activar-Desactivar). Separa de dónde llegó cada cotización: tienda en línea, orgánico, pagado, directo,
 * referido o evento. Cada origen tiene un ID ORG-### que se asigna solo.
 * Aditiva: crea quote_origins y agrega a quotes el origen y quién/cuándo lo asignó (todo opcional).
 */
return new class extends Migration
{
    /** [nombre, grupo, descripción, activo] en el orden del diseño aprobado. */
    private const SEED = [
        ['Tienda en línea', 'E-commerce', 'Pedido o cotización desde la tienda en línea', true],
        ['Sitio web', 'Orgánico', 'Formulario o contacto del sitio sin pauta', true],
        ['Google Ads', 'Pagado', 'Campañas de Google (búsqueda, PMax)', true],
        ['Meta Ads', 'Pagado', 'Campañas de Facebook e Instagram', true],
        ['WhatsApp', 'Directo', 'Mensaje directo al WhatsApp de ventas', true],
        ['Llamada', 'Directo', 'Llamada telefónica a la oficina', true],
        ['Cliente existente', 'Directo', 'Recompra o nuevo proyecto de un cliente', true],
        ['Recomendación', 'Referido', 'Lo recomendó un cliente o un aliado', true],
        ['Expo / feria', 'Evento', 'Contacto hecho en una expo o feria', false],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('quote_origins')) {
            Schema::create('quote_origins', function (Blueprint $table) {
                $table->id();
                $table->string('code', 12)->unique();
                $table->string('name', 60)->unique();
                $table->string('group', 30)->default('Directo');
                $table->string('description', 160)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        Schema::table('quotes', function (Blueprint $table) {
            if (! Schema::hasColumn('quotes', 'quote_origin_id')) {
                $table->unsignedBigInteger('quote_origin_id')->nullable()->index();
            }
            if (! Schema::hasColumn('quotes', 'quote_origin_set_by')) {
                $table->unsignedBigInteger('quote_origin_set_by')->nullable();
            }
            if (! Schema::hasColumn('quotes', 'quote_origin_set_at')) {
                $table->timestamp('quote_origin_set_at')->nullable();
            }
        });

        $now = now();
        foreach (self::SEED as $i => [$name, $group, $desc, $active]) {
            if (DB::table('quote_origins')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
                continue;
            }
            $id = DB::table('quote_origins')->insertGetId([
                'code' => 'ORG-TMP-' . ($i + 1), 'name' => $name, 'group' => $group, 'description' => $desc,
                'sort_order' => ($i + 1) * 10, 'is_active' => $active, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('quote_origins')->where('id', $id)->update(['code' => sprintf('ORG-%03d', $id)]);
        }
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            foreach (['quote_origin_id', 'quote_origin_set_by', 'quote_origin_set_at'] as $c) {
                if (Schema::hasColumn('quotes', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
        Schema::dropIfExists('quote_origins');
    }
};
