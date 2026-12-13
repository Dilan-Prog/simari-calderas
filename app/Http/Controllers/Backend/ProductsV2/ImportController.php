<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Exports\ProductsV2\ImportErrorsExport;
use App\Http\Controllers\Controller;
use App\Services\Products\ProductImportWizard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Asistente «Importar productos» de la vista SAP: 4 pasos (archivo, mapear,
 * validar, confirmar). Nada se guarda hasta el paso 4. Ver
 * App\Services\Products\ProductImportWizard.
 */
class ImportController extends Controller
{
    public function index()
    {
        return view('admin.products-v2.import', [
            'fields' => ProductImportWizard::FIELDS,
            'required' => ProductImportWizard::REQUIRED,
            'canCreate' => $this->can('create'),
            'canEdit' => $this->can('edit'),
        ]);
    }

    /** Paso 1: sube y lee el archivo; devuelve encabezados, muestras y la detección automática. */
    public function upload(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv,txt|max:5120',
            'mode' => 'required|in:create,update,upsert',
        ], [
            'file.required' => 'Elige un archivo .xlsx, .xls o .csv.',
            'file.file' => 'El archivo recibido no es válido.',
            'file.mimes' => 'El archivo debe ser .xlsx, .xls o .csv.',
            'file.max' => 'El archivo pesa más de 5 MB. Divídelo en dos.',
            'mode.in' => 'Elige cómo importar: crear, actualizar o crear y actualizar.',
        ]);

        $mode = $request->input('mode');
        if ($denied = $this->denyMode($mode)) {
            return $denied;
        }

        $ext = strtolower($request->file('file')->getClientOriginalExtension());
        if (!in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            return response()->json(['message' => 'El archivo debe ser .xlsx, .xls o .csv.', 'errors' => ['file' => ['El archivo debe ser .xlsx, .xls o .csv.']]], 422);
        }

        try {
            [$uuid, $state] = (new ProductImportWizard())->start($request->file('file'), $mode, (int) auth()->id());
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['file' => [$e->getMessage()]]], 422);
        }

        return response()->json($this->summary($state));
    }

    /** Paso 2 → 3: guarda modo, mapeo y correcciones; valida todas las filas. */
    public function validateRows(Request $request, string $uuid): JsonResponse
    {
        $state = $this->state($uuid);
        $data = $request->validate([
            'mode' => 'nullable|in:create,update,upsert',
            'mapping' => 'nullable|array',
            'mapping.*' => 'nullable|string',
            'edits' => 'nullable|array',
        ]);

        if (!empty($data['mode'])) {
            if ($denied = $this->denyMode($data['mode'])) {
                return $denied;
            }
            $state['mode'] = $data['mode'];
        }
        if (array_key_exists('mapping', $data) && is_array($data['mapping'])) {
            $state['mapping'] = $this->normalizeMapping($state, $data['mapping']);
        }
        if (!empty($data['edits']) && is_array($data['edits'])) {
            foreach ($data['edits'] as $row => $fields) {
                if (!is_array($fields)) {
                    continue;
                }
                foreach ($fields as $field => $value) {
                    if (array_key_exists($field, ProductImportWizard::FIELDS)) {
                        $state['edits'][(int) $row][$field] = is_scalar($value) || $value === null ? $value : null;
                    }
                }
            }
        }

        $check = ProductImportWizard::checkMapping($state['mapping'], $state['mode']);
        ProductImportWizard::saveState($uuid, $state);
        if ($check['duplicates'] || $check['missing']) {
            return response()->json([
                'message' => 'Revisa el mapeo de columnas.',
                'mapping_check' => $this->labelCheck($check),
            ], 422);
        }

        $result = (new ProductImportWizard())->validateAll($state);
        foreach ($result['rows'] as &$row) {
            unset($row['all']);
        }

        return response()->json([
            'mode' => $state['mode'],
            'counts' => $result['counts'],
            'rows' => $result['rows'],
        ]);
    }

    /** «Descargar errores»: las filas con error, con la columna «Error». */
    public function errors(string $uuid)
    {
        $state = $this->state($uuid);
        $result = (new ProductImportWizard())->validateAll($state);
        $headers = array_values($state['headers']);
        $byRow = [];
        foreach ($state['rows'] as $r) {
            $byRow[$r['row']] = $r;
        }

        $rows = [];
        foreach ($result['rows'] as $row) {
            if ($row['status'] !== 'error') {
                continue;
            }
            $raw = $byRow[$row['row']];
            $cells = [];
            foreach (array_keys($state['headers']) as $i) {
                $field = $state['mapping'][$i]['field'] ?? null;
                $cells[] = ($field && array_key_exists($field, $state['edits'][$row['row']] ?? []))
                    ? $state['edits'][$row['row']][$field]
                    : ($raw['cells'][$i] ?? null);
            }
            $errors = [];
            foreach ($row['errors'] as $field => $msg) {
                $errors[] = (ProductImportWizard::FIELDS[$field]['label'] ?? $field) . ': ' . $msg;
            }
            $rows[] = array_merge([$row['row']], $cells, [implode(' ', $errors)]);
        }

        return Excel::download(new ImportErrorsExport($headers, $rows), 'errores-importacion-' . now()->format('Y-m-d') . '.xlsx');
    }

    /**
     * Paso 4. Con simulate=1 no guarda nada: responde lo que pasaría. Sin él,
     * procesa el lote de 200 filas que empieza en offset; el navegador pide el
     * siguiente hasta done=true (así se ve el avance y se puede detener entre
     * lotes).
     */
    public function run(Request $request, string $uuid): JsonResponse
    {
        $state = $this->state($uuid);
        if ($denied = $this->denyMode($state['mode'])) {
            return $denied;
        }

        $check = ProductImportWizard::checkMapping($state['mapping'], $state['mode']);
        if ($check['duplicates'] || $check['missing']) {
            return response()->json(['message' => 'Revisa el mapeo de columnas.', 'mapping_check' => $this->labelCheck($check)], 422);
        }

        if ($request->boolean('simulate')) {
            $result = (new ProductImportWizard())->validateAll($state);

            return response()->json([
                'simulated' => true,
                'counts' => $result['counts'],
                'message' => sprintf(
                    'Simulación: se crearían %d, se actualizarían %d y se omitirían %d filas. No se guardó nada.',
                    $result['counts']['create'],
                    $result['counts']['update'],
                    $result['counts']['skip']
                ),
            ]);
        }

        $offset = max(0, (int) $request->input('offset', 0));
        if ($offset === 0) {
            $state['results'] = ['created' => [], 'updated' => [], 'skipped' => [], 'image_failures' => [], 'warnings' => []];
            $state['processed'] = 0;
        } elseif ($offset !== (int) ($state['processed'] ?? 0)) {
            return response()->json(['message' => 'Ese lote ya se procesó o falta uno anterior. Vuelve a empezar la importación.'], 409);
        }

        @set_time_limit(300);
        try {
            $progress = (new ProductImportWizard())->runChunk($state, $offset);
        } catch (\Throwable $e) {
            Log::error('Products v2 import chunk failed', ['uuid' => $uuid, 'offset' => $offset, 'message' => $e->getMessage(), 'file' => $e->getFile() . ':' . $e->getLine()]);

            return response()->json([
                'message' => 'No se pudo guardar el lote que empieza en la fila ' . ($state['rows'][$offset]['row'] ?? '?') . '. Ese lote no se guardó; los anteriores sí.',
                'debug' => $e->getMessage(),
            ], 500);
        }
        ProductImportWizard::saveState($uuid, $state);

        $payload = $progress;
        if ($progress['done']) {
            $payload['results'] = $this->resultsWithLinks($state['results']);
            ProductImportWizard::discard($uuid);
        }

        return response()->json($payload);
    }

    /** «Cancelar importación» antes de confirmar: borra el archivo temporal. */
    public function discard(string $uuid): JsonResponse
    {
        $this->state($uuid);
        ProductImportWizard::discard($uuid);

        return response()->json(['ok' => true]);
    }

    // ── auxiliares ──────────────────────────────────────────────────

    private function state(string $uuid): array
    {
        $state = ProductImportWizard::loadState($uuid);
        abort_if(!$state, 404, 'La importación ya no existe. Vuelve a subir el archivo.');
        abort_if((int) $state['user_id'] !== (int) auth()->id(), 403);

        return $state;
    }

    private function can(string $action): bool
    {
        $user = auth()->user();

        return $user && $user->hasPermission('products', $action);
    }

    private function denyMode(string $mode): ?JsonResponse
    {
        $needs = match ($mode) {
            'create' => ['create'],
            'update' => ['edit'],
            default => ['create', 'edit'],
        };
        foreach ($needs as $action) {
            if (!$this->can($action)) {
                $verb = $action === 'create' ? 'crear' : 'editar';

                return response()->json(['message' => "Tu rol no tiene permiso para {$verb} productos."], 403);
            }
        }

        return null;
    }

    /** Mapeo enviado por el navegador: índice de columna => campo ('' = ignorar). */
    private function normalizeMapping(array $state, array $input): array
    {
        $mapping = [];
        foreach ($state['headers'] as $i => $header) {
            $previous = $state['mapping'][$i] ?? ['field' => null, 'status' => 'none'];
            $field = array_key_exists((string) $i, $input) || array_key_exists($i, $input) ? ($input[$i] ?? $input[(string) $i]) : $previous['field'];
            $field = ($field !== null && $field !== '' && array_key_exists($field, ProductImportWizard::FIELDS)) ? $field : null;
            $status = $field === null ? ($previous['field'] !== null ? 'ignored' : 'none')
                : ($field === $previous['field'] ? $previous['status'] : 'manual');
            $mapping[$i] = ['field' => $field, 'status' => $status];
        }

        return $mapping;
    }

    private function labelCheck(array $check): array
    {
        $label = fn ($f) => ProductImportWizard::FIELDS[$f]['label'] ?? $f;

        return [
            'duplicates' => array_map($label, $check['duplicates']),
            'missing' => array_map($label, $check['missing']),
        ];
    }

    private function summary(array $state): array
    {
        $columns = [];
        foreach ($state['headers'] as $i => $header) {
            $sample = null;
            foreach ($state['rows'] as $row) {
                if (($row['cells'][$i] ?? null) !== null) {
                    $sample = $row['cells'][$i];
                    break;
                }
            }
            $columns[] = [
                'index' => $i,
                'header' => $header,
                'sample' => is_scalar($sample) ? (string) $sample : null,
                'field' => $state['mapping'][$i]['field'] ?? null,
                'status' => $state['mapping'][$i]['status'] ?? 'none',
            ];
        }

        return [
            'uuid' => $state['uuid'],
            'mode' => $state['mode'],
            'file' => [
                'name' => $state['original_name'],
                'size' => $state['size'],
                'sheet' => $state['sheet'],
                'rows' => count($state['rows']),
                'columns' => count($state['headers']),
            ],
            'columns' => $columns,
        ];
    }

    private function resultsWithLinks(array $results): array
    {
        $link = function (array $p) {
            $p['url'] = \Illuminate\Support\Facades\Route::has('admin.products-v2.show')
                ? route('admin.products-v2.show', $p['id'])
                : route('admin.products.edit', $p['id']);

            return $p;
        };
        $results['created'] = array_map($link, $results['created']);
        $results['updated'] = array_map($link, $results['updated']);

        return $results;
    }
}
