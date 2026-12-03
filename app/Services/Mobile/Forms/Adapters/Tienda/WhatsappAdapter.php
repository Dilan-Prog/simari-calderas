<?php

namespace App\Services\Mobile\Forms\Adapters\Tienda;

use App\Http\Controllers\Backend\WhatsappAccountController;
use App\Http\Controllers\Backend\WhatsappConnectionTestController;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Services\Mobile\Forms\WriteContext;
use App\Services\WhatsappBaileysService;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * WhatsApp (el módulo lista conversaciones): solo dos acciones sobre la cuenta
 * de la conversación, las mismas del panel de Integraciones.
 *  - reconnect: WhatsappAccountController::qrReconnect() (cuentas QR). El QR
 *    nunca viaja a la app (no se puede escanear con el mismo teléfono): si la
 *    sesión pide vincular, se avisa que se haga desde el panel web.
 *  - test_connection: WhatsappConnectionTestController::connection() (cuentas de
 *    Meta) o estado de la sesión + servicio (cuentas QR). Solo lectura.
 * Nunca se exponen tokens ni secretos. El resultado va en `warnings`.
 */
class WhatsappAdapter extends TiendaAdapter
{
    public function values(Model $record): array
    {
        /** @var WhatsappConversation $record */
        $account = $record->account;

        return [
            'account_name'    => $account?->name,
            'connection_type' => $account ? ($account->isQr() ? WhatsappAccount::CONNECTION_QR : WhatsappAccount::CONNECTION_META) : null,
            'session_status'  => $account?->session_status,
        ];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        throw new DomainException('Las conversaciones de WhatsApp se crean desde el Embudo de Venta.');
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw new DomainException('Las conversaciones no se editan desde aquí.');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new DomainException('Las conversaciones no se eliminan desde la app.');
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var WhatsappConversation $record */
        $account = $record->account;
        if (! $account) {
            throw new DomainException('La conversación no tiene una cuenta de WhatsApp asignada.');
        }

        match ($action) {
            'reconnect' => $this->reconnect($account, $ctx),
            'test_connection' => $this->testConnection($account, $ctx),
            default => throw new NotFoundHttpException("Acción «{$action}» no disponible."),
        };

        return $record->fresh();
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        /** @var WhatsappConversation $record */
        $account = $record->account;

        return match ($action) {
            'reconnect' => (bool) $account?->isQr(),
            'test_connection' => $account !== null,
            default => false,
        };
    }

    private function reconnect(WhatsappAccount $account, WriteContext $ctx): void
    {
        if (! $account->isQr()) {
            throw new DomainException('Esta cuenta usa la API de Meta: no tiene sesión que reconectar. Usa «Probar conexión».');
        }

        $body = $this->callPanel(WhatsappAccountController::class, 'qrReconnect', [], $ctx, ['whatsappAccount' => $account]);

        if (($body['reachable'] ?? true) === false) {
            throw new DomainException('El servicio de WhatsApp QR no está corriendo. Avisa al administrador.');
        }

        $this->warnings[] = match ($body['status'] ?? null) {
            'connected' => 'Sesión de WhatsApp reconectada.',
            'qr_pending' => 'La sesión necesita vincularse de nuevo: escanea el código QR desde el panel web (Integraciones > WhatsApp QR) en una computadora.',
            default => 'Reconexión solicitada. Estado actual: ' . ($body['status'] ?? 'desconocido') . '.',
        };
    }

    private function testConnection(WhatsappAccount $account, WriteContext $ctx): void
    {
        if ($account->isQr()) {
            $qr = app(WhatsappBaileysService::class);
            $health = $qr->health();
            if (! ($health['ok'] ?? false)) {
                $this->warnings[] = 'Servicio de WhatsApp QR: ' . ($health['message'] ?? 'no responde.');

                return;
            }
            $status = $qr->sessionStatus($account)['status'] ?? $account->session_status;
            $this->warnings[] = $status === 'connected'
                ? 'Conexión correcta: la sesión de WhatsApp QR está activa.'
                : "El servicio responde, pero la sesión está «{$status}». Usa «Reconectar».";

            return;
        }

        $body = $this->callPanel(WhatsappConnectionTestController::class, 'connection', [], $ctx, ['whatsappAccount' => $account]);
        $failed = collect($body['checks'] ?? [])->where('status', 'fail');

        if (! empty($body['ok'])) {
            $this->warnings[] = 'Conexión correcta con Meta (número y token).';
        }
        foreach ($failed as $check) {
            $this->warnings[] = ($check['label'] ?? 'Revisión') . ': ' . ($check['detail'] ?? 'falló');
        }
    }
}
