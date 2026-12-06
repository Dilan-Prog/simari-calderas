<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bandeja de leads > respuestas rápidas configurables (antes eran texto fijo en la vista).
     * Cada respuesta elige en qué canales aparece: WhatsApp API, WhatsApp Web (QR) y/o Correo.
     * Se siembran las 6 que ya existían para que nada cambie al migrar.
     */
    public function up(): void
    {
        if (! Schema::hasTable('lead_quick_replies')) {
            Schema::create('lead_quick_replies', function (Blueprint $table) {
                $table->id();
                $table->string('name', 60);
                $table->text('body');
                $table->json('channels');
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });

            $all = json_encode(['wa_api', 'wa_qr', 'email']);
            $now = now();
            $defaults = [
                'Saludo' => 'Hola {nombre}, gracias por escribir a Equiterm Industries. ¿En qué podemos ayudarte?',
                'Pedir datos' => 'Para preparar tu cotización, ¿nos compartes tu nombre, empresa, ciudad y correo electrónico?',
                'Cotización en proceso' => 'Perfecto, ya estamos preparando tu cotización. Te la enviamos por este medio en breve.',
                'Confirmar modelo' => '¿Nos confirmas el modelo exacto y la cantidad de piezas que necesitas?',
                'Horario' => 'Nuestro horario de atención es de lunes a viernes de 9:00 a 18:00 h y sábados de 9:00 a 14:00 h.',
                'Agendar llamada' => '¿Te parece si te llamamos para revisar los detalles? Indícanos el horario que te acomode.',
            ];
            $i = 0;
            foreach ($defaults as $name => $body) {
                DB::table('lead_quick_replies')->insert([
                    'name' => $name, 'body' => $body, 'channels' => $all, 'sort_order' => ++$i * 10,
                    'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        Cache::forget('lead_quick_replies.table');
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_quick_replies');
        Cache::forget('lead_quick_replies.table');
    }
};
