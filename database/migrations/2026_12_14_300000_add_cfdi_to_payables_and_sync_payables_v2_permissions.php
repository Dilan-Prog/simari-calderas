<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cuentas por pagar v2 (vista SAP): datos del CFDI recibido del proveedor (pestaña «Factura del proveedor»,
     * aprobada) y las filas de permiso del módulo nuevo `payables-v2`. Solo aditiva e idempotente.
     */
    public function up(): void
    {
        if (Schema::hasTable('payables')) {
            Schema::table('payables', function (Blueprint $table) {
                if (! Schema::hasColumn('payables', 'cfdi_uuid')) {
                    $table->string('cfdi_uuid', 36)->nullable()->after('supplier_invoice');
                }
                if (! Schema::hasColumn('payables', 'cfdi_series_folio')) {
                    $table->string('cfdi_series_folio', 60)->nullable()->after('cfdi_uuid');
                }
                if (! Schema::hasColumn('payables', 'cfdi_date')) {
                    $table->date('cfdi_date')->nullable()->after('cfdi_series_folio');
                }
                if (! Schema::hasColumn('payables', 'cfdi_rfc_emisor')) {
                    $table->string('cfdi_rfc_emisor', 13)->nullable()->after('cfdi_date');
                }
                if (! Schema::hasColumn('payables', 'cfdi_total')) {
                    $table->decimal('cfdi_total', 14, 2)->nullable()->after('cfdi_rfc_emisor');
                }
            });
        }

        if (Schema::hasTable('permissions')) {
            Permission::syncFromConfig();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payables')) {
            Schema::table('payables', function (Blueprint $table) {
                foreach (['cfdi_total', 'cfdi_rfc_emisor', 'cfdi_date', 'cfdi_series_folio', 'cfdi_uuid'] as $col) {
                    if (Schema::hasColumn('payables', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
