<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Cotizaciones v2 (decisión D2): «Clave» de los tipos de servicio para la ayuda F4 (SRV-MANT, SRV-INST…).
     * Hoy la tabla solo tiene id, name e is_active. Se rellena la clave de los existentes con
     * SRV- + las primeras 4 letras del nombre (sin acentos), con sufijo numérico si se repite.
     */
    public function up(): void
    {
        if (! Schema::hasTable('service_types') || Schema::hasColumn('service_types', 'code')) {
            return;
        }

        Schema::table('service_types', function (Blueprint $table) {
            $table->string('code', 20)->nullable()->unique()->after('id');
        });

        $used = [];
        foreach (DB::table('service_types')->orderBy('id')->get(['id', 'name']) as $row) {
            $code = self::suggest((string) $row->name, $used);
            $used[$code] = true;
            DB::table('service_types')->where('id', $row->id)->update(['code' => $code]);
        }
    }

    public static function suggest(string $name, array $used): string
    {
        $base = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($name)));
        $base = 'SRV-' . (substr($base, 0, 4) ?: 'TIPO');
        $code = $base;
        $n = 2;
        while (isset($used[$code])) {
            $code = $base . $n++;
        }

        return $code;
    }

    public function down(): void
    {
        if (Schema::hasTable('service_types') && Schema::hasColumn('service_types', 'code')) {
            Schema::table('service_types', function (Blueprint $table) {
                $table->dropUnique(['code']);
                $table->dropColumn('code');
            });
        }
    }
};
