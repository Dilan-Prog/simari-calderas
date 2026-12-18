<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tipo de material del producto (nullable). Los productos existentes quedan como FERT (Producto terminado). */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('material_type_id')->nullable()->after('brand_id')
                ->constrained('material_types')->nullOnDelete();
        });

        $fertId = DB::table('material_types')->where('code', 'FERT')->value('id');
        if ($fertId) {
            DB::table('products')->whereNull('material_type_id')->update(['material_type_id' => $fertId]);
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('material_type_id');
        });
    }
};
