<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ficha del lead: cargo del contacto + etiquetas reutilizables (las mismas de
 * la tabla `tags` que ya usan los Negocios) para leads y clientes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('leads', 'contact_position')) {
            Schema::table('leads', function (Blueprint $t) {
                $t->string('contact_position', 120)->nullable()->after('contact_company');
            });
        }

        if (! Schema::hasTable('lead_tag')) {
            Schema::create('lead_tag', function (Blueprint $t) {
                $t->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
                $t->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
                $t->timestamps();
                $t->primary(['lead_id', 'tag_id']);
            });
        }

        if (! Schema::hasTable('customer_tag')) {
            Schema::create('customer_tag', function (Blueprint $t) {
                $t->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $t->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
                $t->timestamps();
                $t->primary(['customer_id', 'tag_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_tag');
        Schema::dropIfExists('lead_tag');
        if (Schema::hasColumn('leads', 'contact_position')) {
            Schema::table('leads', fn (Blueprint $t) => $t->dropColumn('contact_position'));
        }
    }
};
