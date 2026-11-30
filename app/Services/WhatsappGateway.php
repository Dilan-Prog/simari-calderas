<?php

namespace App\Services;

use App\Models\WhatsappAccount;

/**
 * Punto único para elegir el canal de envío de WhatsApp según el tipo de cuenta.
 *
 * - API oficial de Meta (`meta_cloud_api` o null) → WhatsappService: ventana de 24 h y plantillas aprobadas.
 * - WhatsApp Web por QR (`baileys_qr`) → WhatsappBaileysService (microservicio whatsapp-qr-service):
 *   texto libre en cualquier momento, sin plantillas.
 *
 * Los dos servicios cumplen el mismo contrato: sendTextMessage(), sendTemplateMessage(),
 * approvedTemplates(), isWithin24hWindow() y la propiedad pública $lastError. Si el
 * proveedor no acepta el mensaje, el WhatsappMessage se crea SIN external_message_id
 * y $lastError trae ['message' => ..., 'code' => ...]; el que llama decide si lo borra.
 */
class WhatsappGateway
{
    public function __construct(
        private WhatsappService $meta,
        private WhatsappBaileysService $qr,
    ) {}

    public function for(WhatsappAccount $account): WhatsappService|WhatsappBaileysService
    {
        return $account->isQr() ? $this->qr : $this->meta;
    }

    /** Las plantillas aprobadas solo existen en la API oficial. */
    public function supportsTemplates(WhatsappAccount $account): bool
    {
        return $account->isMeta();
    }

    /** La regla de 24 h de Meta no aplica a WhatsApp Web (QR). */
    public function requires24hWindow(WhatsappAccount $account): bool
    {
        return $account->isMeta();
    }
}
