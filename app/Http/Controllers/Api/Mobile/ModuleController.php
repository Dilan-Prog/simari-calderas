<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Services\Mobile\ModuleCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

    private function authorizeModule(Request $request, string $module): array
    {
        $def = $this->catalog->find($module);
        abort_if(! $def, 404, 'Módulo no disponible en la app.');
        abort_if(! $request->user()->hasPermission($module, 'view'), 403, 'No tienes permiso para acceder a este módulo.');

        return $def;
    }
}
