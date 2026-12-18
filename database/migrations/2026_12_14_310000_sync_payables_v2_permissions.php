<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cuentas por pagar v2 (vista SAP): filas de permiso del módulo nuevo `payables-v2`. Solo aditiva e idempotente.
     * El CFDI del proveedor vive en la tabla compartida finance_cfdis (cfdiable_type = payable).
     */
    public function up(): void
    {
        if (Schema::hasTable('permissions')) {
            Permission::syncFromConfig();
        }
    }

    public function down(): void
    {
    }
};
