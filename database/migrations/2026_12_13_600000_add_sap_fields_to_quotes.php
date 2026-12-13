<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cotizaciones v2 (diseño SAP, decisiones D1/D2/D5/D7 del 13 dic 2026): datos de cabecera que el diseño
     * aprobado captura y que hoy no existen. Todo nullable y aditivo: la vista clásica, la app móvil y la API
     * no los mandan y no los borran (QuoteService solo los toca si vienen en el request).
     *  - Datos comerciales: % de descuento global (el importe sigue en discount_total), garantía, forma de pago,
     *    notas internas (no se imprimen).
     *  - Facturación (CFDI) de la cotización: uso, régimen, CP fiscal, método y forma de pago SAT (sin timbrar).
     *  - Cuentas por cobrar: días de crédito y % de anticipo.
     *  - Envío: método, paquetería, dirección y costo.
     *  - Servicio técnico: tipo, fecha, hora, duración, técnico y dirección (prellenan «Generar servicio»).
     * El contacto (quotes.contact_id) lo agrega la migración de Clientes 2026_12_13_500100.
     */
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            if (! Schema::hasColumn('quotes', 'discount_percent')) {
                $table->decimal('discount_percent', 5, 2)->nullable()->after('discount_total');
            }
            if (! Schema::hasColumn('quotes', 'warranty')) {
                $table->string('warranty', 60)->nullable()->after('delivery_time');
                $table->string('payment_terms', 500)->nullable()->after('warranty');
                $table->text('internal_notes')->nullable()->after('notes');
            }
            if (! Schema::hasColumn('quotes', 'cfdi_use')) {
                $table->string('cfdi_use', 4)->nullable();
                $table->string('tax_regime', 3)->nullable();
                $table->string('fiscal_zip', 5)->nullable();
                $table->string('sat_payment_method', 3)->nullable();
                $table->string('sat_payment_form', 2)->nullable();
            }
            if (! Schema::hasColumn('quotes', 'credit_days')) {
                $table->unsignedSmallInteger('credit_days')->nullable();
                $table->decimal('advance_percent', 5, 2)->nullable();
            }
            if (! Schema::hasColumn('quotes', 'shipping_method')) {
                $table->string('shipping_method', 20)->nullable();
                $table->string('shipping_carrier', 40)->nullable();
                $table->foreignId('shipping_address_id')->nullable()->constrained('customer_addresses')->nullOnDelete();
                $table->decimal('shipping_cost', 12, 2)->nullable();
            }
            if (! Schema::hasColumn('quotes', 'service_type_id')) {
                $table->foreignId('service_type_id')->nullable()->constrained('service_types')->nullOnDelete();
                $table->date('service_date')->nullable();
                $table->time('service_time')->nullable();
                $table->string('service_duration', 20)->nullable();
                $table->foreignId('technician_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('service_address_id')->nullable()->constrained('customer_addresses')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            foreach (['shipping_address_id', 'service_type_id', 'technician_user_id', 'service_address_id'] as $fk) {
                if (Schema::hasColumn('quotes', $fk)) {
                    $table->dropConstrainedForeignId($fk);
                }
            }
            $cols = array_filter([
                'discount_percent', 'warranty', 'payment_terms', 'internal_notes',
                'cfdi_use', 'tax_regime', 'fiscal_zip', 'sat_payment_method', 'sat_payment_form',
                'credit_days', 'advance_percent', 'shipping_method', 'shipping_carrier', 'shipping_cost',
                'service_date', 'service_time', 'service_duration',
            ], fn ($c) => Schema::hasColumn('quotes', $c));
            if ($cols) {
                $table->dropColumn(array_values($cols));
            }
        });
    }
};
