<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audiencias v2 (13 dic 2026), solo aditiva:
 *  - audiences.type: 'rules' (dinámica por reglas, la de siempre) | 'manual' (personalizada: miembros a mano,
 *    armada desde el Inbox con «Agregar a audiencia…»). Las existentes quedan como 'rules'.
 *  - audience_members: los leads de una audiencia manual. Borrar el lead o la audiencia borra la fila; el lead sigue en su bandeja.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('audiences', 'type')) {
            Schema::table('audiences', function (Blueprint $t) {
                $t->string('type', 20)->default('rules')->after('description');
            });
        }

        if (! Schema::hasTable('audience_members')) {
            Schema::create('audience_members', function (Blueprint $t) {
                $t->id();
                $t->foreignId('audience_id')->constrained('audiences')->cascadeOnDelete();
                $t->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
                $t->string('source', 30)->nullable();   // inbox_entrada | inbox_correo | audiencias
                $t->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
                $t->unique(['audience_id', 'lead_id']);
                $t->index('lead_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audience_members');
        if (Schema::hasColumn('audiences', 'type')) {
            Schema::table('audiences', function (Blueprint $t) {
                $t->dropColumn('type');
            });
        }
    }
};
