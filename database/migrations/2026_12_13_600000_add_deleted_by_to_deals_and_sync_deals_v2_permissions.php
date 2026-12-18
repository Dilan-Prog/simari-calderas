<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Negocios v2 (vista SAP): quién mandó el negocio a la papelera (`deals.deleted_by`) y las filas de
     * permiso del módulo nuevo `deals-v2` (config/modules.php). Solo aditiva; idempotente.
     */
    public function up(): void
    {
        if (Schema::hasTable('deals') && ! Schema::hasColumn('deals', 'deleted_by')) {
            Schema::table('deals', function (Blueprint $table) {
                $table->foreignId('deleted_by')->nullable()->after('deleted_at')->constrained('users')->nullOnDelete();
            });
        }

        if (Schema::hasTable('permissions')) {
            Permission::syncFromConfig();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('deals') && Schema::hasColumn('deals', 'deleted_by')) {
            Schema::table('deals', function (Blueprint $table) {
                $table->dropConstrainedForeignId('deleted_by');
            });
        }
    }
};
