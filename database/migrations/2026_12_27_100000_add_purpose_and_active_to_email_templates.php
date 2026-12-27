<?php

use App\Support\EmailTemplates\Blocks;
use App\Support\EmailTemplates\Catalog;
use App\Support\EmailTemplates\Starters;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plantillas de correo para toda la tienda: para qué es cada una (purpose) y si se ofrece (is_active). A las que ya
 * existen se les pone el uso por las variables que traen. Agrega ocho plantillas listas para elegir; ninguna se asigna:
 * los correos siguen saliendo como hasta hoy.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('email_templates', 'purpose')) {
            Schema::table('email_templates', function (Blueprint $table) {
                $table->string('purpose', 20)->nullable()->after('type')->index();
                $table->boolean('is_active')->default(true)->after('purpose');
            });
        }
        foreach (DB::table('email_templates')->whereNull('purpose')->get(['id', 'subject', 'html_body', 'system_key']) as $t) {
            DB::table('email_templates')->where('id', $t->id)->update([
                'purpose' => $t->system_key === 'quote_manual_send' ? 'cotizacion' : Catalog::guess($t->subject . ' ' . $t->html_body),
            ]);
        }
        foreach (Starters::seeds() as [$name, $use, $subject, $blocks]) {
            if (DB::table('email_templates')->where('name', $name)->exists()) {
                continue;
            }
            DB::table('email_templates')->insert([
                'name' => $name, 'subject' => $subject, 'type' => 'transaccional', 'purpose' => $use, 'is_active' => true,
                'html_body' => Blocks::html($blocks, $use), 'blocks_json' => json_encode($blocks, JSON_UNESCAPED_UNICODE), 'builder_mode' => 'code',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('email_templates', function (Blueprint $table) {
            $table->dropIndex(['purpose']);
            $table->dropColumn(['purpose', 'is_active']);
        });
    }
};
