<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Clientes v2 (decisión D1, 13 dic 2026): varias personas de contacto por cliente.
     * El contacto que hoy vive en el propio cliente (first_name/last_name/email/phone) pasa a ser
     * el «Principal» y se mantiene sincronizado con el cliente (App\Models\Customer::booted).
     * La app móvil y la API siguen leyendo las columnas del cliente: no cambian.
     */
    public function up(): void
    {
        if (!Schema::hasTable('customer_contacts')) {
            Schema::create('customer_contacts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->string('name', 200);
                $table->string('position', 120)->nullable();
                $table->string('email', 150)->nullable();
                $table->string('phone', 30)->nullable();
                $table->boolean('is_primary')->default(false);
                $table->text('notes')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['customer_id', 'is_primary']);
            });
        }

        // Relleno: un contacto principal por cliente con los datos de hoy.
        DB::table('customers')->orderBy('id')->select(['id', 'first_name', 'last_name', 'email', 'phone', 'created_at'])
            ->chunkById(500, function ($rows) {
                $have = DB::table('customer_contacts')->whereIn('customer_id', $rows->pluck('id'))->where('is_primary', true)->pluck('customer_id')->all();
                $insert = [];
                foreach ($rows as $r) {
                    if (in_array($r->id, $have, true)) {
                        continue;
                    }
                    $name = trim(($r->first_name ?? '') . ' ' . ($r->last_name ?? ''));
                    $insert[] = [
                        'customer_id' => $r->id, 'name' => $name !== '' ? $name : 'Contacto principal',
                        'email' => $r->email, 'phone' => $r->phone, 'is_primary' => true, 'sort_order' => 0,
                        'created_at' => $r->created_at ?? now(), 'updated_at' => now(),
                    ];
                }
                if ($insert) {
                    DB::table('customer_contacts')->insert($insert);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_contacts');
    }
};
