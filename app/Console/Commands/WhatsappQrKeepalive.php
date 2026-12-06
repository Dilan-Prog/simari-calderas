<?php

namespace App\Console\Commands;

use App\Services\WhatsappBaileysService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Mantiene despierto el servicio de WhatsApp QR (whatsapp-qr-service/).
 *
 * Hostinger (Web Apps de Node.js) apaga la app cuando pasa 300 s sin recibir una
 * petición HTTP ("lsnode: no request in 300 seconds, exit"), y al apagarse se caen
 * las sesiones de WhatsApp. Este comando corre cada minuto desde el scheduler y
 * llama a GET /health (respuesta inmediata, no toca las sesiones), así nunca llega
 * a los 5 minutos sin actividad.
 */
class WhatsappQrKeepalive extends Command
{
    protected $signature = 'whatsapp-qr:keepalive';

    protected $description = 'Hace ping al servicio de WhatsApp QR para que el hosting no lo apague por inactividad';

    public function handle(WhatsappBaileysService $qr): int
    {
        if (blank(config('services.whatsapp_qr.url'))) {
            return self::SUCCESS; // sin servicio QR configurado no hay nada que mantener
        }

        $health = $qr->health();

        if (! $health['ok']) {
            // Un aviso por hora como mucho: si el servicio está caído no se llena el log cada minuto.
            if (Cache::add('whatsapp-qr:keepalive:warned', true, 3600)) {
                Log::warning('whatsapp-qr:keepalive: el servicio de WhatsApp QR no respondió', ['message' => $health['message']]);
            }
            $this->warn((string) $health['message']);

            return self::FAILURE;
        }

        Cache::forget('whatsapp-qr:keepalive:warned');

        return self::SUCCESS;
    }
}
