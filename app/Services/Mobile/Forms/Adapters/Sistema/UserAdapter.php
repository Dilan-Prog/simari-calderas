<?php

namespace App\Services\Mobile\Forms\Adapters\Sistema;

use App\Http\Controllers\Backend\UserManageController;
use App\Models\User;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Usuarios del personal desde la app: alta, edición y desactivar/reactivar.
 *
 * Reutiliza UserManageController::store/update (mismas reglas del panel, con
 * la corrección R-01: solo un administrador crea, edita, cambia la contraseña o
 * asigna el rol de un administrador). Los efectos de seguridad viven en el
 * modelo User (R-08 caché de permisos; W-01 revocar tokens de la app al cambiar
 * contraseña, rol o suspender).
 *
 * Nunca devuelve contraseña ni RFC/CURP/NSS: son campos `secret` (solo
 * `has_value`; vacío = conservar).
 */
class UserAdapter extends BaseAdapter
{
    use CallsPanelController;

    private const SECRETS = ['rfc', 'curp', 'social_segurity_number'];

    private const SCALARS = ['first_name', 'last_name', 'email', 'position', 'phone', 'status', 'role_id'];

    public function values(Model $record): array
    {
        /** @var User $record */
        $out = [];
        foreach (self::SCALARS as $key) {
            $out[$key] = $record->getAttribute($key);
        }
        $out['password'] = ['has_value' => filled($record->getAuthPassword())];
        foreach (self::SECRETS as $key) {
            $out[$key] = ['has_value' => filled($record->getAttribute($key))];
        }
        $out['notification_copies'] = $record->notificationCopies()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        $out['emergency_contacts'] = $record->contactEmergency()->orderBy('id')->get(['name', 'phone', 'relationship'])
            ->map(fn ($c) => ['name' => $c->name, 'phone' => $c->phone, 'relationship' => $c->relationship])->all();

        return $out;
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $input = $this->panelInput($data, null);
        $request = $this->panelRequest($ctx, $input);

        return DB::transaction(function () use ($request) {
            $response = app(UserManageController::class)->store($request);
            $id = $this->json($response)['user']['id'] ?? null;

            return User::findOrFail($id);
        });
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var User $record */
        $input = $this->panelInput($data, $record);
        $request = $this->panelRequest($ctx, $input, 'PUT');

        return DB::transaction(function () use ($request, $record) {
            app(UserManageController::class)->update($request, (string) $record->getKey());

            return $record->fresh();
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        // La app no borra usuarios (solo los desactiva): ver `actions`.
        throw new DomainException('Desde la app los usuarios no se eliminan; usa «Desactivar acceso».');
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var User $record */
        return match ($action) {
            'suspend'  => $this->changeStatus($record, 'suspended', $ctx),
            'activate' => $this->changeStatus($record, 'active', $ctx),
            default    => parent::action($action, $record, $data, $ctx),
        };
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return match ($action) {
            'suspend'  => $record->getAttribute('status') !== 'suspended',
            'activate' => $record->getAttribute('status') === 'suspended',
            default    => false,
        };
    }

    private function changeStatus(User $record, string $status, WriteContext $ctx): Model
    {
        if ($status === 'suspended' && (int) $record->getKey() === (int) $ctx->user->getKey()) {
            throw new DomainException('No puedes desactivar tu propio acceso.');
        }
        if ($record->status === $status) {
            return $record;
        }

        // Mismo camino que una edición (reglas y R-01 del panel).
        return $this->update($record, ['status' => $status], $ctx);
    }

    /**
     * Cuerpo para UserManageController a partir del formulario de la app. En
     * edición, lo que no venga se conserva (secretos vacíos, copias y contactos
     * ausentes), porque el panel exige o reemplaza todos esos campos.
     */
    private function panelInput(array $data, ?User $record): array
    {
        $input = [];
        foreach (self::SCALARS as $key) {
            $input[$key] = array_key_exists($key, $data) ? $data[$key] : $record?->getAttribute($key);
        }
        if (is_string($input['email'] ?? null)) {
            $input['email'] = trim($input['email']);
        }

        foreach (self::SECRETS as $key) {
            $value = $data[$key] ?? null;
            if (is_string($value)) {
                $value = strtoupper(trim($value));
            }
            $input[$key] = filled($value) ? $value : $record?->getAttribute($key);
        }

        // La app captura la contraseña una vez; el panel pide confirmación.
        $password = $data['password'] ?? null;
        if (filled($password)) {
            $input['password'] = $password;
            $input['password_confirmation'] = $password;
        } elseif (! $record) {
            $input['password'] = null; // el panel responde «obligatorio»
        }

        $copies = array_key_exists('notification_copies', $data)
            ? (array) $data['notification_copies']
            : ($record ? $record->notificationCopies()->pluck('users.id')->all() : []);
        $input['notification_copies'] = array_values(array_map('intval', array_filter($copies, 'is_numeric')));

        $contacts = array_key_exists('emergency_contacts', $data)
            ? (array) $data['emergency_contacts']
            : ($record ? $record->contactEmergency()->orderBy('id')->get(['name', 'phone', 'relationship'])->toArray() : []);
        $input['emergency_contact_name'] = [];
        $input['emergency_phone'] = [];
        $input['relationship'] = [];
        foreach (array_values($contacts) as $i => $c) {
            $input['emergency_contact_name'][$i] = $c['name'] ?? null;
            $input['emergency_phone'][$i] = $c['phone'] ?? null;
            $input['relationship'][$i] = $c['relationship'] ?? null;
        }

        return $input;
    }
}
