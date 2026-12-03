<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Services\Mobile\Forms\FormRegistry;
use App\Services\Mobile\Forms\ModuleWriter;
use App\Services\Mobile\ModuleCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * «Más módulos» de la app móvil: consulta de solo lectura de los módulos del
 * panel declarados en config/mobile_modules/. El permiso es el mismo del
 * panel: `<modulo>,view` (admin ve todo).
 */
class ModuleController extends Controller
{
    public function __construct(private readonly ModuleCatalog $catalog)
    {
    }

    /** GET /api/mobile/v1/modulos */
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->catalog->available($request->user())]);
    }

    /** GET /api/mobile/v1/modulos/{module}?search=&page=&per_page= */
    public function records(Request $request, string $module): JsonResponse
    {
        $def = $this->authorizeModule($request, $module);

        $data = $request->validate([
            'search'   => ['nullable', 'string', 'max:100'],
            'page'     => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $paginator = $this->catalog->paginate($def, $data['search'] ?? null, (int) ($data['per_page'] ?? 25));

        return response()->json([
            'data' => $paginator->getCollection()->map(fn ($r) => $this->catalog->summary($def, $r))->values(),
            'meta' => [
                'module'       => $module,
                'label'        => $this->catalog->label($module, $def),
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    /** GET /api/mobile/v1/modulos/{module}/{id} */
    public function show(Request $request, string $module, int $id): JsonResponse
    {
        $def = $this->authorizeModule($request, $module);
        $record = $this->catalog->findRecord($def, $id);
        abort_if(! $record, 404, 'Registro no encontrado.');

        return response()->json([
            'data' => $this->catalog->detail($def, $record) + [
                'module'       => $module,
                'module_label' => $this->catalog->label($module, $def),
            ],
        ]);
    }

    /**
     * GET /api/mobile/v1/modulos/{module}/sync?desde=ISO&page=&ids=1
     * Cambios para la base local de la app (docs/api-movil-escrituras.md § 3):
     * registros con updated_at > desde (o todos), 200 por página, en orden de
     * updated_at. Con ids=1 devuelve todos los ids visibles.
     */
    public function sync(Request $request, string $module, FormRegistry $forms, ModuleWriter $writer): JsonResponse
    {
        $serverTime = now();
        $user = $request->user();

        // Vista de lectura (mobile_modules) o, si no hay, el módulo escribible.
        $def = $this->catalog->find($module);
        $formDef = $forms->find($module);
        if ($def) {
            abort_if(! $this->catalog->canView($user, $module, $def), 403, 'No tienes permiso para acceder a este módulo.');
            if ($formDef && ! empty($formDef['admin_only'])) {
                abort_if(! $user->isAdmin(), 403, 'Solo un administrador puede consultar este módulo.');
            }
            $query = $this->catalog->query($def);
        } else {
            $formDef = $forms->authorize($user, $module);
            $query = (new $formDef['model']())->newQuery();
        }

        $data = $request->validate([
            'desde' => ['nullable', 'date'],
            'page'  => ['nullable', 'integer', 'min:1'],
            'ids'   => ['nullable', 'boolean'],
        ]);

        $model = $query->getModel();
        if ($request->boolean('ids')) {
            return response()->json(['ids' => $query->orderBy($model->getQualifiedKeyName())->pluck($model->getQualifiedKeyName())->all()]);
        }

        $updatedAt = $model->usesTimestamps() ? $model->getUpdatedAtColumn() : null;
        if ($updatedAt) {
            if (! empty($data['desde'])) {
                $query->where($model->qualifyColumn($updatedAt), '>=', Carbon::parse($data['desde'])->setTimezone(config('app.timezone')));
            }
            $query->orderBy($model->qualifyColumn($updatedAt));
        }
        $paginator = $query->orderBy($model->getQualifiedKeyName())->paginate(200, ['*'], 'page', (int) ($data['page'] ?? 1));

        $rows = $paginator->getCollection()->map(function (Model $record) use ($def, $formDef, $forms, $writer) {
            if ($def) {
                $row = $this->catalog->summary($def, $record);
                $detail = $this->catalog->detail($def, $record);
            } else {
                $row = $writer->minimalRow($formDef, $record);
                $detail = $row + ['fields' => [], 'children' => []];
            }

            return ['id' => $record->getKey(), 'version' => $forms->version($record), 'row' => $row, 'detail' => $detail];
        })->values();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'server_time'  => $serverTime->toIso8601String(),
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    private function authorizeModule(Request $request, string $module): array
    {
        $def = $this->catalog->find($module);
        abort_if(! $def, 404, 'Módulo no disponible en la app.');
        abort_if(! $this->catalog->canView($request->user(), $module, $def), 403, 'No tienes permiso para acceder a este módulo.');

        return $def;
    }
}
