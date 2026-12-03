<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Services\Mobile\Forms\ConflictException;
use App\Services\Mobile\Forms\FieldDependencies;
use App\Services\Mobile\Forms\FormCatalog;
use App\Services\Mobile\Forms\FormRegistry;
use App\Services\Mobile\Forms\ModuleWriter;
use Closure;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Escrituras genéricas de módulos desde la app móvil (alta, edición, borrado y
 * acciones) declaradas en config/mobile_forms/. Contrato: docs/api-movil-escrituras.md.
 *
 * Las escrituras pasan por el middleware `mobile.idempotent` (Idempotency-Key
 * obligatoria). Errores del adaptador: ValidationException 422, DomainException
 * 422, ConflictException 409, ModelNotFound 404, AuthorizationException 403.
 */
class ModuleFormController extends Controller
{
    public function __construct(
        private readonly FormRegistry $registry,
        private readonly ModuleWriter $writer,
        private readonly FormCatalog $catalog,
    ) {
    }

    /** GET /formularios */
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->registry->available($request->user())]);
    }

    /** GET /modulos/{module}/esquema */
    public function schema(Request $request, string $module): JsonResponse
    {
        $user = $request->user();
        $def = $this->registry->authorize($user, $module);

        $permissions = [
            'create' => $this->registry->can($user, $module, $def, 'create'),
            'edit'   => $this->registry->can($user, $module, $def, 'update'),
            'delete' => $this->registry->can($user, $module, $def, 'delete'),
            'actions' => [],
        ];
        foreach (array_keys($this->registry->actions($def)) as $a) {
            $permissions['actions'][$a] = $this->registry->can($user, $module, $def, 'action', $a);
        }
        $permissions['actions'] = (object) $permissions['actions'];

        return response()->json($this->registry->schema($module, $def) + ['permissions' => $permissions]);
    }

    /** GET /modulos/{module}/catalogo/{field}?q=&page=&ids[]=&record_id=&depends[campo]= */
    public function catalog(Request $request, string $module, string $field): JsonResponse
    {
        $def = $this->registry->authorize($request->user(), $module);
        $data = $request->validate([
            'q'         => ['nullable', 'string', 'max:100'],
            'page'      => ['nullable', 'integer', 'min:1'],
            'ids'       => ['nullable', 'array', 'max:200'],
            'ids.*'     => ['nullable'],
            'record_id' => ['nullable', 'integer', 'min:1'],
            'depends'   => ['nullable', 'array', 'max:20'],
            'depends.*' => ['nullable', 'string', 'max:100'],
        ]);

        $definition = $this->registry->resolveField($def, $field);
        abort_if(! $definition, 404, 'El campo no existe en el formulario.');

        // Catálogo dependiente (§ 1): registro sobre el que se edita / ejecuta la acción.
        $record = null;
        if (! empty($data['record_id'])) {
            try {
                $record = $this->registry->findRecord($module, $def, (int) $data['record_id'], false, true);
            } catch (ModelNotFoundException) {
                abort(404, 'Registro no encontrado.');
            }
        } elseif (FieldDependencies::usesRecord($definition) && ! FieldDependencies::isCallback($definition) && empty($data['ids'])) {
            return response()->json(['message' => 'Este catálogo depende del registro: manda record_id.', 'errors' => ['record_id' => ['Este catálogo depende del registro: manda record_id.']]], 422);
        }

        try {
            $result = $this->catalog->options(
                $module, $definition, $request->user(), $data['q'] ?? null, (int) ($data['page'] ?? 1),
                (array) ($data['ids'] ?? []), $record, (array) ($data['depends'] ?? []),
            );
        } catch (InvalidArgumentException) {
            abort(404, 'El campo no tiene catálogo.');
        }

        return response()->json($result);
    }

    /** GET /modulos/{module}/{id}/valores */
    public function values(Request $request, string $module, int $id): JsonResponse
    {
        $user = $request->user();
        $def = $this->registry->authorize($user, $module);

        $actions = $this->registry->actions($def);
        $canEdit = $this->registry->can($user, $module, $def, 'update');
        $allowed = array_filter(array_keys($actions), fn ($a) => $this->registry->can($user, $module, $def, 'action', $a));
        abort_if(! $canEdit && ! $allowed, 403, 'No tienes permiso para modificar este módulo.');

        return $this->guard(function () use ($module, $def, $id, $actions, $allowed) {
            $record = $this->registry->findRecord($module, $def, $id);
            $adapter = $this->registry->adapter($module, $def);
            $values = $adapter->values($record);
            $state = array_merge($record->attributesToArray(), $values);

            $out = [];
            foreach ($actions as $a => $action) {
                $enabled = in_array($a, $allowed, true)
                    && FormRegistry::matchesVisibleWhen($action['visible_when'] ?? null, $state)
                    && $adapter->actionEnabled($a, $record);
                $out[] = ['key' => $a, 'enabled' => $enabled];
            }

            return response()->json([
                'values'  => (object) $values,
                'version' => $this->registry->version($record),
                'actions' => $out,
            ]);
        });
    }

    /** POST /modulos/{module} */
    public function store(Request $request, string $module): JsonResponse
    {
        return $this->write($request, $module, 'create');
    }

    /** PUT /modulos/{module}/{id} */
    public function update(Request $request, string $module, int $id): JsonResponse
    {
        return $this->write($request, $module, 'update', $id);
    }

    /** DELETE /modulos/{module}/{id}?base_version= */
    public function destroy(Request $request, string $module, int $id): JsonResponse
    {
        return $this->write($request, $module, 'delete', $id);
    }

    /** POST /modulos/{module}/{id}/acciones/{action} */
    public function action(Request $request, string $module, int $id, string $action): JsonResponse
    {
        return $this->write($request, $module, 'action', $id, $action);
    }

    private function write(Request $request, string $module, string $op, ?int $id = null, ?string $action = null): JsonResponse
    {
        $user = $request->user();
        $def = $this->registry->authorize($user, $module, $op, $action);

        return $this->guard(function () use ($request, $user, $module, $def, $op, $id, $action) {
            $parsed = $this->writer->parse($request);
            $ctx = $this->writer->context($request, $user, $parsed);
            [$status, $body] = $this->writer->run($module, $def, $op, $id, $ctx, $parsed['data'], $action);

            return response()->json($body, $status);
        });
    }

    /** Convierte las excepciones del adaptador en las respuestas del contrato. */
    private function guard(Closure $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (ConflictException $e) {
            return response()->json([
                'message'  => $e->getMessage(),
                'conflict' => [
                    'server_version' => $e->serverVersion,
                    'server_values'  => (object) $e->serverValues,
                ],
            ], 409);
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'Registro no encontrado.'], 404);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage() ?: 'No tienes permiso para realizar esta operación.'], 403);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
