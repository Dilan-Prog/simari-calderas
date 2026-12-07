<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audiencias: segmentos dinámicos de contactos (leads y/o clientes) definidos por reglas.
 * Los miembros se calculan al vuelo (App\Services\AudienceBuilder); last_count es solo una foto
 * del último cálculo. email_list_id liga la lista de Email marketing creada con "Sincronizar".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('audiences')) {
            return;
        }

        Schema::create('audiences', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->text('description')->nullable();
            $t->string('entity', 20)->default('leads');   // leads | customers | both
            $t->string('match', 10)->default('all');      // all | any
            $t->json('rules')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedInteger('last_count')->nullable();
            $t->timestamp('last_computed_at')->nullable();
            $t->foreignId('email_list_id')->nullable()->constrained('email_lists')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audiences');
    }
};
