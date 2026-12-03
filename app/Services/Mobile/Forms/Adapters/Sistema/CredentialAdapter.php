<?php

namespace App\Services\Mobile\Forms\Adapters\Sistema;

use App\Http\Controllers\Backend\CredentialController;
use App\Models\Credential;
use App\Services\ExternalDatabaseConnectionService;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;

/**
 * Credenciales (solo administradores): alta, edición, borrado y «Probar
 * conexión», con los métodos de CredentialController. El `payload` (JSON
 * cifrado) nunca sale del servidor: solo `has_value`; vacío = conservar.
 */
class CredentialAdapter extends BaseAdapter
{
    use CallsPanelController;

    public function values(Model $record): array
    {
        /** @var Credential $record */
        return [
            'name'    => $record->name,
            'type'    => $record->type,
            'payload' => ['has_value' => filled($record->getAttribute('encrypted_payload'))],
        ];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $request = $this->panelRequest($ctx, $this->panelInput($data, null));
        app(CredentialController::class)->store($request);

        return Credential::where('created_by', $ctx->user->getKey())->latest('id')->firstOrFail();
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Credential $record */
        $request = $this->panelRequest($ctx, $this->panelInput($data, $record), 'PUT');
        app(CredentialController::class)->update($request, $record);

        return $record->fresh();
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        $this->panelRequest($ctx, []);
        app(CredentialController::class)->destroy($record);
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        if ($action !== 'test_connection') {
            return parent::action($action, $record, $data, $ctx);
        }

        /** @var Credential $record */
        // Vacío = probar los datos guardados (descifrados solo en el servidor).
        $payload = filled($data['payload'] ?? null) ? $data['payload'] : ($record->payload ?? []);
        $request = $this->panelRequest($ctx, ['type' => $record->type, 'payload' => $payload]);
        $response = app(CredentialController::class)->testConnection($request, app(ExternalDatabaseConnectionService::class));
        $body = $this->json($response);

        if (empty($body['ok'])) {
            throw new DomainException((string) ($body['message'] ?? 'No se pudo conectar.'));
        }

        $this->result = ['ok' => true, 'message' => (string) ($body['message'] ?? 'Conexión exitosa.')];
        $this->warnings[] = $this->result['message'];

        return $record;
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return $action === 'test_connection' && $record->getAttribute('type') === 'mysql';
    }

    private function panelInput(array $data, ?Credential $record): array
    {
        $payload = $data['payload'] ?? null;
        if (is_array($payload)) {
            $payload = json_encode($payload);
        }

        return [
            'name'    => array_key_exists('name', $data) ? $data['name'] : $record?->name,
            'type'    => array_key_exists('type', $data) ? $data['type'] : $record?->type,
            'payload' => filled($payload) ? (string) $payload : null,
        ];
    }
}
