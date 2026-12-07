<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\WhatsappAccount;
use App\Services\WhatsappBaileysService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * CRUD del catálogo "Cuentas de WhatsApp" (admin). Modal-based con
 * respuestas JSON, mismo patrón que CredentialController — el
 * access_token real nunca sale del servidor (el modelo lo oculta con
 * $hidden), así que editar una cuenta re-captura el token desde cero.
 *
 * Dos tipos de conexión (connection_type):
 *  - meta_cloud_api: API oficial de Meta (número, Phone Number ID, token...).
 *  - baileys_qr: WhatsApp Web por QR (microservicio whatsapp-qr-service). Solo
 *    lleva nombre; el número lo reporta el microservicio al vincular la sesión.
 */
class WhatsappAccountController extends Controller
{
    /**
     * La pantalla standalone se fusionó dentro de Integraciones (paneles
     * "WhatsApp API" / "WhatsApp QR") -- este GET ya no tiene vista propia,
     * solo redirige para no dejar bookmarks/enlaces viejos rotos. store/
     * update/destroy/edit/qrStatus siguen siendo el backend real, ahora
     * consumido por fetch desde admin.integrations.index.
     */
    public function index()
    {
        return redirect()->route('admin.integrations.index');
    }

    private function validateAccount(Request $request, ?WhatsappAccount $existing = null): array
    {
        // En edición el tipo no cambia: manda el de la cuenta guardada.
        $isQr = $existing
            ? $existing->isQr()
            : $request->input('connection_type') === WhatsappAccount::CONNECTION_QR;

        if ($isQr) {
            return $request->validate([
                'name'            => 'required|string|max:100',
                'connection_type' => 'nullable|in:meta_cloud_api,baileys_qr',
                'is_active'       => 'nullable|boolean',
            ]);
        }

        return $request->validate([
            'name'                          => 'required|string|max:100',
            'phone_number'                  => 'required|string|max:30',
            'phone_number_id'               => 'nullable|string|max:100',
            'whatsapp_business_account_id'  => 'nullable|string|max:100',
            'webhook_verify_token'          => 'nullable|string|max:100',
            'access_token'                  => 'nullable|string',
            'app_secret'                    => 'nullable|string',
            'connection_type'               => 'nullable|in:meta_cloud_api,baileys_qr',
            'is_active'                     => 'nullable|boolean',
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateAccount($request);

        $account = new WhatsappAccount();
        $account->name = $data['name'];
        $account->is_active = $request->boolean('is_active', true);

        if (($data['connection_type'] ?? null) === WhatsappAccount::CONNECTION_QR) {
            // Sin credenciales de Meta: el número llega del microservicio al escanear el QR.
            $account->provider = WhatsappAccount::CONNECTION_QR;
            $account->connection_type = WhatsappAccount::CONNECTION_QR;
            $account->phone_number = '';
            $account->session_status = 'disconnected';
            $account->save();

            return response()->json(['success' => true, 'whatsappAccount' => $account]);
        }

        $account->phone_number = $data['phone_number'] ?? null;
        $account->phone_number_id = $data['phone_number_id'] ?? null;
        $account->whatsapp_business_account_id = $data['whatsapp_business_account_id'] ?? null;
        $account->webhook_verify_token = $data['webhook_verify_token'] ?? null;
        $account->provider = 'meta_cloud_api';
        $account->connection_type = WhatsappAccount::CONNECTION_META;

        if (filled($data['access_token'] ?? null)) {
            $account->encrypted_access_token = WhatsappAccount::encryptAccessToken($data['access_token']);
        }

        if (filled($data['app_secret'] ?? null)) {
            $account->encrypted_app_secret = WhatsappAccount::encryptAppSecret($data['app_secret']);
        }

        $account->save();

        return response()->json(['success' => true, 'whatsappAccount' => $account]);
    }

    public function edit(WhatsappAccount $whatsappAccount)
    {
        return response()->json([
            'id'                            => $whatsappAccount->id,
            'name'                          => $whatsappAccount->name,
            'connection_type'               => $whatsappAccount->isQr() ? WhatsappAccount::CONNECTION_QR : WhatsappAccount::CONNECTION_META,
            'session_status'                => $whatsappAccount->session_status,
            'phone_number'                  => $whatsappAccount->phone_number,
            'phone_number_id'               => $whatsappAccount->phone_number_id,
            'whatsapp_business_account_id'  => $whatsappAccount->whatsapp_business_account_id,
            'webhook_verify_token'          => $whatsappAccount->webhook_verify_token,
            'is_active'                     => $whatsappAccount->is_active,
            'webhook_url'                   => $whatsappAccount->isQr() ? route('whatsapp.qr.webhook') : route('whatsapp.webhook.receive'),
        ]);
    }

    public function update(Request $request, WhatsappAccount $whatsappAccount)
    {
        $data = $this->validateAccount($request, $whatsappAccount);

        $whatsappAccount->name = $data['name'];
        $whatsappAccount->is_active = $request->boolean('is_active', true);

        if ($whatsappAccount->isQr()) {
            $whatsappAccount->save();

            return response()->json(['success' => true, 'whatsappAccount' => $whatsappAccount]);
        }

        $whatsappAccount->phone_number = $data['phone_number'];
        $whatsappAccount->phone_number_id = $data['phone_number_id'] ?? null;
        $whatsappAccount->whatsapp_business_account_id = $data['whatsapp_business_account_id'] ?? null;
        $whatsappAccount->webhook_verify_token = $data['webhook_verify_token'] ?? null;

        if (filled($data['access_token'] ?? null)) {
            $whatsappAccount->encrypted_access_token = WhatsappAccount::encryptAccessToken($data['access_token']);
        }

        if (filled($data['app_secret'] ?? null)) {
            $whatsappAccount->encrypted_app_secret = WhatsappAccount::encryptAppSecret($data['app_secret']);
        }

        $whatsappAccount->save();

        return response()->json(['success' => true, 'whatsappAccount' => $whatsappAccount]);
    }

    public function destroy(WhatsappAccount $whatsappAccount, WhatsappBaileysService $qr)
    {
        $accountId = $whatsappAccount->id;
        $isQr = $whatsappAccount->isQr();

        // Una cuenta QR primero se desvincula del teléfono; si el servicio no responde se
        // borra igual, pero se avisa para que la desvinculen a mano en el teléfono.
        $logoutOk = true;
        if ($isQr && filled($whatsappAccount->session_id)) {
            $logoutOk = $qr->logout($whatsappAccount);
        }

        $whatsappAccount->delete();

        // Archivos recibidos por esa cuenta (WhatsappQrWebhookController::storeMedia).
        if ($isQr) {
            rescue(fn () => Storage::disk('public')->deleteDirectory('whatsapp-media/' . $accountId), null, true);
            rescue(fn () => \Illuminate\Support\Facades\File::deleteDirectory(\App\Support\UploadPath::full('whatsapp-media/' . $accountId)), null, true);
        }

        return response()->json(array_filter([
            'success' => true,
            'warning' => $logoutOk ? null
                : 'Se borró la cuenta, pero no se pudo cerrar la sesión en el teléfono; desvincúlala desde WhatsApp > Dispositivos vinculados.',
        ]));
    }

    // -- WhatsApp QR (Baileys) ---------------------------------------------

    /**
     * Sondeo del modal "Escanea el código QR" (cada 2-3 s). Si la cuenta no tiene sesión
     * activa (nueva, desconectada o desvinculada) el sondeo la inicia (startSession
     * devuelve el primer QR); los siguientes solo consultan el estado, que puede traer un
     * QR renovado mientras siga 'qr_pending' (los códigos de Baileys expiran).
     */
    public function qrStatus(WhatsappAccount $whatsappAccount, WhatsappBaileysService $qr)
    {
        if (! $whatsappAccount->isQr()) {
            return response()->json(['message' => 'Esta cuenta no se conecta por QR.'], 422);
        }

        $result = in_array($whatsappAccount->session_status, [null, '', 'disconnected', 'logged_out'], true)
            ? $qr->startSession($whatsappAccount)
            : $qr->sessionStatus($whatsappAccount);

        return response()->json($this->qrPayload($whatsappAccount, $result));
    }

    /** "Reconectar": vuelve a iniciar la sesión (si quedó desvinculada, genera un QR nuevo). */
    public function qrReconnect(Request $request, WhatsappAccount $whatsappAccount, WhatsappBaileysService $qr)
    {
        if (! $whatsappAccount->isQr()) {
            return response()->json(['message' => 'Esta cuenta no se conecta por QR.'], 422);
        }

        // fresh=1: las credenciales guardadas ya no reconectan (se queda en "Generando código QR…"):
        // se descartan y el servicio genera un QR nuevo para volver a vincular el teléfono.
        $fresh = $request->boolean('fresh');

        return response()->json($this->qrPayload($whatsappAccount, $qr->startSession($whatsappAccount, $fresh)));
    }

    /** "Desvincular": cierra la sesión de WhatsApp Web en el teléfono. */
    public function qrLogout(WhatsappAccount $whatsappAccount, WhatsappBaileysService $qr)
    {
        if (! $whatsappAccount->isQr()) {
            return response()->json(['message' => 'Esta cuenta no se conecta por QR.'], 422);
        }

        $ok = $qr->logout($whatsappAccount);

        return response()->json([
            'success' => true,
            'status'  => 'logged_out',
            'message' => $ok
                ? 'Sesión cerrada.'
                : 'La cuenta quedó desvinculada aquí, pero el servicio de WhatsApp QR no respondió; revisa Dispositivos vinculados en el teléfono.',
        ]);
    }

    /** ¿Está corriendo el microservicio? Lo consulta el panel WhatsApp QR al abrirse. */
    public function qrHealth(WhatsappBaileysService $qr)
    {
        return response()->json($qr->health());
    }

    private function qrPayload(WhatsappAccount $account, array $result): array
    {
        $account->refresh();
        $reachable = $result['reachable'] ?? true;

        return [
            'status'       => $result['status'],
            'qr'           => $result['qr'],
            'reachable'    => $reachable,
            'message'      => $reachable ? null : 'El servicio de WhatsApp QR no está corriendo.',
            'phone_number' => $account->phone_number ?: null,
        ];
    }
}
