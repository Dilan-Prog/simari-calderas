<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Layouts (variantes) del grid ALV, por usuario (tabla sap_grid_layouts).
 * config: {columns:[{key, visible, width}], sort:{col,dir}, filters:{key:expr},
 *          sums:bool, subtotals:bool, perPage, query:{...}}
 */
class GridLayoutController extends Controller
{
    private const MAX_PER_USER = 20;

    public function index(Request $request): JsonResponse
    {
        $grid = $this->gridKey($request);

        return response()->json([
            'layouts' => DB::table('sap_grid_layouts')
                ->where('user_id', auth()->id())
                ->where('grid_key', $grid)
                ->orderBy('name')
                ->get(['id', 'name', 'is_default', 'config'])
                ->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'is_default' => (bool) $l->is_default, 'config' => json_decode($l->config, true)])
                ->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $grid = $this->gridKey($request);

        $count = DB::table('sap_grid_layouts')->where('user_id', auth()->id())->where('grid_key', $grid)->count();
        if ($count >= self::MAX_PER_USER) {
            return response()->json(['message' => 'Llegaste al máximo de ' . self::MAX_PER_USER . ' variantes. Borra una para guardar otra.'], 422);
        }
        if ($this->nameTaken($grid, $data['name'])) {
            return response()->json(['message' => 'Ya tienes una variante con ese nombre.', 'errors' => ['name' => ['Ya tienes una variante con ese nombre.']]], 422);
        }

        if (!empty($data['is_default'])) {
            $this->clearDefault($grid);
        }

        $id = DB::table('sap_grid_layouts')->insertGetId([
            'user_id'    => auth()->id(),
            'grid_key'   => $grid,
            'name'       => trim($data['name']),
            'is_default' => (bool) ($data['is_default'] ?? false),
            'config'     => json_encode($data['config']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['ok' => true, 'id' => $id]);
    }

    public function update(Request $request, int $layout): JsonResponse
    {
        $row = $this->own($layout);
        $data = $this->validated($request, partial: true);

        $patch = ['updated_at' => now()];
        if (isset($data['name'])) {
            if ($this->nameTaken($row->grid_key, $data['name'], $row->id)) {
                return response()->json(['message' => 'Ya tienes una variante con ese nombre.', 'errors' => ['name' => ['Ya tienes una variante con ese nombre.']]], 422);
            }
            $patch['name'] = trim($data['name']);
        }
        if (array_key_exists('config', $data) && $data['config'] !== null) {
            $patch['config'] = json_encode($data['config']);
        }
        if (array_key_exists('is_default', $data) && $data['is_default'] !== null) {
            if ($data['is_default']) {
                $this->clearDefault($row->grid_key);
            }
            $patch['is_default'] = (bool) $data['is_default'];
        }

        DB::table('sap_grid_layouts')->where('id', $row->id)->update($patch);

        return response()->json(['ok' => true]);
    }

    public function destroy(int $layout): JsonResponse
    {
        $row = $this->own($layout);
        DB::table('sap_grid_layouts')->where('id', $row->id)->delete();

        return response()->json(['ok' => true]);
    }

    private function validated(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'name'       => [$req, 'string', 'max:60', 'regex:/\S/'],
            'config'     => [$req, 'array'],
            'config.columns' => ['sometimes', 'array', 'max:120'],
            'config.columns.*.key' => ['required_with:config.columns', 'string', 'max:40'],
            'config.columns.*.visible' => ['sometimes', 'boolean'],
            'config.columns.*.width' => ['sometimes', 'nullable', 'integer', 'min:36', 'max:600'],
            'config.sort' => ['sometimes', 'nullable', 'array'],
            'config.filters' => ['sometimes', 'nullable', 'array', 'max:40'],
            'config.perPage' => ['sometimes', 'nullable'],
            // Filtros de campo de la hoja (q, status, kpi…): sin regla, validate() los descartaba.
            'config.query' => ['sometimes', 'nullable', 'array', 'max:20'],
            'is_default' => ['sometimes', 'nullable', 'boolean'],
        ], [
            'name.required' => 'Escribe un nombre para la variante.',
            'name.regex'    => 'Escribe un nombre para la variante.',
        ]);
    }

    private function gridKey(Request $request): string
    {
        // Una ruta puede fijar su hoja con ->defaults('grid', '…') (p. ej. orders-v2); si no, la manda el cliente.
        $grid = (string) ($request->route('grid') ?? $request->input('grid', ListController::GRID_KEY));

        // Otras hojas SAP (p. ej. 'clients-v2') guardan sus layouts aquí con su propia clave.
        return preg_match('/^[a-z0-9][a-z0-9.\-]{1,39}$/', $grid) ? $grid : ListController::GRID_KEY;
    }

    private function own(int $id): object
    {
        $row = DB::table('sap_grid_layouts')->where('id', $id)->where('user_id', auth()->id())->first();
        abort_if(!$row, 404);

        return $row;
    }

    private function nameTaken(string $grid, string $name, ?int $exceptId = null): bool
    {
        return DB::table('sap_grid_layouts')
            ->where('user_id', auth()->id())
            ->where('grid_key', $grid)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])
            ->exists();
    }

    private function clearDefault(string $grid): void
    {
        DB::table('sap_grid_layouts')->where('user_id', auth()->id())->where('grid_key', $grid)->update(['is_default' => false]);
    }
}
