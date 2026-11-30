<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * JID de WhatsApp del contacto (cuentas QR / Baileys). WhatsApp a veces
 * identifica al contacto con un id anónimo "@lid" en lugar de su número:
 * para poder contestarle hay que mandar a ese JID, no al teléfono. Se guarda
 * solo cuando llega uno; las conversaciones de la API de Meta lo dejan null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->string('contact_jid', 100)->nullable()->after('contact_phone');
        });

        // El webhook del QR deduplica por external_message_id (mensajes y acuses).
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->index('external_message_id');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->dropIndex(['external_message_id']);
        });

        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->dropColumn('contact_jid');
        });
    }
};
