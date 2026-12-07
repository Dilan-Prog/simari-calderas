<?php

namespace App\Http\Controllers\Api\Whatsapp;

use App\Http\Controllers\Controller;
use App\Http\Resources\WhatsappMessageResource;
use App\Models\Customer;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Services\WhatsappBaileysService;
use App\Services\WhatsappGateway;
use App\Services\WhatsappService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Puente de entrada N8N -> envío de WhatsApp. Wrapper delgado: NO reimplementa
 * el envío (eso vive en WhatsappService/WhatsappBaileysService), solo valida
 * la entrada, resuelve/crea la WhatsappConversation destino y llama al mismo
 * contrato público (sendTextMessage/sendTemplateMessage/isWithin24hWindow)
 * que ya usa el panel (Embudo de Venta, WhatsappFunnelController).
 *
 * El servicio se elige con WhatsappGateway según el tipo de cuenta: API oficial
 * de Meta (ventana de 24 h y plantillas) o WhatsApp Web por QR (texto libre
 * siempre; las plantillas se rechazan con 422).
 */
class WhatsappSendController extends Controller
{
    public function __construct(private WhatsappGateway $gateway) {}

    private function resolveService(WhatsappAccount $account): WhatsappService|WhatsappBaileysService
    {
        return $this->gateway->for($account);
    }

    public function send(WhatsappAccount $account, Request $request): JsonResponse
    {
        $data = $request->validate([
            'to'            => ['required', 'string', 'max:32'],
            'type'          => ['required', 'in:text,template'],
            'text'          => ['required_if:type,text', 'nullable', 'string'],
            'template_name' => ['required_if:type,template', 'nullable', 'string', 'max:150'],
            'params'        => ['nullable', 'array'],
        ]);

        if (!$account->is_active) {
            throw ValidationException::withMessages([
                'account' => ['Esta cuenta de WhatsApp está desactivada.'],
            ]);
        }

        if ($account->isQr()) {
            if ($data['type'] === 'template') {
                throw ValidationException::withMessages([
                    'type' => ['Las plantillas solo existen en la API oficial de Meta. Para una cuenta de WhatsApp QR envía type=text.'],
                ]);
            }
            if (!app(\App\Services\WhatsappBaileysService::class)->ensureReady($account)) {
                throw ValidationException::withMessages([
                    'account' => ['La sesión de WhatsApp QR está desconectada. Vincula el número en Integraciones > WhatsApp QR.'],
                ]);
            }
        }

        $conversation = WhatsappConversation::firstOrCreate(
            [
                'account_id'    => $account->id,
                'contact_phone' => $data['to'],
            ],
            [
                'customer_id'  => Customer::where('phone', $data['to'])->value('id'),
                'status'       => 'open',
                'started_at'   => now(),
                'unread_count' => 0,
            ]
        );

        $service = $this->resolveService($account);

        if ($data['type'] === 'text') {
            if ($this->gateway->requires24hWindow($account) && !$service->isWithin24hWindow($conversation)) {
                throw ValidationException::withMessages([
                    'type' => ['La ventana de 24h para texto libre está cerrada. Usa type=template con una plantilla aprobada para reabrir la conversación.'],
                ]);
            }

            $message = $service->sendTextMessage($conversation, $data['text']);
        } else {
            $message = $service->sendTemplateMessage(
                $conversation,
                $data['template_name'],
                $data['params'] ?? []
            );
        }

        if ($account->isQr() && !$message->external_message_id) {
            // El microservicio QR no aceptó el mensaje: no se deja en el historial como enviado.
            $message->delete();
            $detail = $service->lastError['message'] ?? null;

            return response()->json([
                'message' => 'WhatsApp QR no aceptó el mensaje' . ($detail ? ': ' . $detail : '.'),
            ], 502);
        }

        return response()->json(['data' => new WhatsappMessageResource($message)], 201);
    }
}
