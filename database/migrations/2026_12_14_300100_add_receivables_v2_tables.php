<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cuentas por Cobrar v2 (solo agrega):
 *  - collection_activities: gestiones de cobranza (llamada, correo, visita…, con promesa de pago).
 *  - payments.method: método del cobro/pago (SPEI, cheque, depósito, efectivo, tarjeta…); payment_method_id
 *    sigue siendo la cuenta / banco que recibe.
 *  - Filas de permiso del módulo nuevo `receivables-v2` (config/modules.php).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('collection_activities')) {
            Schema::create('collection_activities', function (Blueprint $table) {
                $table->id();
                $table->foreignId('receivable_id')->constrained('receivables')->cascadeOnDelete();
                $table->date('activity_date');
                $table->string('type', 20);                       // llamada | correo | whatsapp | visita | sms
                $table->string('contact', 150)->nullable();
                $table->text('result')->nullable();
                $table->date('promise_date')->nullable();
                $table->decimal('promise_amount', 14, 2)->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['receivable_id', 'activity_date']);
            });
        }

        if (Schema::hasTable('payments') && ! Schema::hasColumn('payments', 'method')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->string('method', 30)->nullable()->after('payment_method_id');
            });
        }

        if (Schema::hasTable('permissions')) {
            Permission::syncFromConfig();
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payments', 'method')) {
            Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('method'));
        }
        Schema::dropIfExists('collection_activities');
    }
};
