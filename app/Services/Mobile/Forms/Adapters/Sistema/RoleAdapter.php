<?php

namespace App\Services\Mobile\Forms\Adapters\Sistema;

use App\Http\Controllers\Backend\RoleController;
use App\Models\Role;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Roles desde la app: alta, edición (nombre y matriz de permisos) y borrado.
 *
 * Reutiliza RoleController::store/update/destroy: nombres «admin»/«administrador»
 * reservados para administradores, acciones sin «Ver» descartadas, el rol
 * administrador solo lo edita un administrador y nunca se borra (R-01), y la
 * caché de permisos de sus usuarios se limpia al guardar (R-08).
 *
 * La matriz va en un multiselect por acción (perm_view, perm_create, …) con las
 * claves de config/modules.php; el panel la recibe como "modulo:accion".
 */
class RoleAdapter extends BaseAdapter
{
    use CallsPanelController;

    public const ACTIONS = ['view', 'create', 'edit', 'delete', 'log'];

    public function values(Model $record): array
    {
        /** @var Role $record */
        $out = [
            'name_role'        => $record->name_role,
            'name_role_es'     => $record->name_role_es,
            'description_role' => $record->description_role,
        ];
        $perms = $record->permissions()->get(['module', 'action']);
        foreach (self::ACTIONS as $action) {
            $out["perm_{$action}"] = $perms->where('action', $action)->pluck('module')->unique()->sort()->values()->all();
        }

        return $out;
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $request = $this->panelRequest($ctx, $this->panelInput($data, null));

        return DB::transaction(function () use ($request) {
            app(RoleController::class)->store($request);

            return Role::where('name_role', $request->input('name_role'))->firstOrFail();
        });
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Role $record */
        $request = $this->panelRequest($ctx, $this->panelInput($data, $record), 'PUT');

        return DB::transaction(function () use ($request, $record) {
            app(RoleController::class)->update($request, (int) $record->getKey());

            return $record->fresh();
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        /** @var Role $record */
        if ($record->isAdmin()) {
            throw new DomainException('No se puede eliminar el rol administrador.');
        }
        $this->panelRequest($ctx, []);

        DB::transaction(function () use ($record) {
            $response = app(RoleController::class)->destroy((int) $record->getKey());
            if ($error = $this->flash($response, 'error')) {
                throw new DomainException($error);
            }
        });
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return false;
    }

    /** Cuerpo para RoleController (en edición se conserva lo que no venga). */
    private function panelInput(array $data, ?Role $record): array
    {
        $current = $record ? $this->values($record) : [];
        $input = [];
        foreach (['name_role', 'name_role_es', 'description_role'] as $key) {
            $input[$key] = array_key_exists($key, $data) ? $data[$key] : ($current[$key] ?? null);
            if (is_string($input[$key])) {
                $input[$key] = trim($input[$key]);
            }
        }

        $permissions = [];
        foreach (self::ACTIONS as $action) {
            $modules = array_key_exists("perm_{$action}", $data) ? (array) $data["perm_{$action}"] : ($current["perm_{$action}"] ?? []);
            foreach ($modules as $module) {
                if (is_string($module) && $module !== '') {
                    $permissions[] = "{$module}:{$action}";
                }
            }
        }
        $input['permissions'] = array_values(array_unique($permissions));

        return $input;
    }
}
