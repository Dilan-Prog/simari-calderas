<?php

namespace App\Http\Controllers\Backend\TasksV2;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Support\TasksV2\TaskRow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Panel «Exportar tareas» (mismo enfoque que Negocios v2). Formatos del diseño: xlsx y csv. Grupos del
 * diseño: Tarea / Fechas / Asignación y origen, todas marcadas al abrir. Alcance Todos (sin eliminadas),
 * Filtrados (los filtros y el chip de la hoja; «Todas» incluye eliminadas) o Seleccionados.
 * Los textos salen de ListController::row() (los mismos que se ven en la hoja).
 */
class ExportController extends Controller
{
    public const GROUPS = [
        'tarea' => 'Tarea',
        'fechas' => 'Fechas',
        'asignacion' => 'Asignación y origen',
    ];

    public const COLUMNS = [
        'folio' => ['label' => 'Folio', 'group' => 'tarea'],
        'title' => ['label' => 'Título', 'group' => 'tarea'],
        'type' => ['label' => 'Tipo', 'group' => 'tarea'],
        'priority' => ['label' => 'Prioridad', 'group' => 'tarea'],
        'status' => ['label' => 'Estado', 'group' => 'tarea'],
        'description' => ['label' => 'Descripción', 'group' => 'tarea'],
        'due_at' => ['label' => 'Vence', 'group' => 'fechas'],
        'created_at' => ['label' => 'Creada', 'group' => 'fechas'],
        'closed_at' => ['label' => 'Cerrada el', 'group' => 'fechas'],
        'owner' => ['label' => 'Responsable', 'group' => 'asignacion'],
        'origin' => ['label' => 'Origen', 'group' => 'asignacion'],
        'related' => ['label' => 'Relacionado con', 'group' => 'asignacion'],
    ];

    private const SCOPES = ['todos' => 'all', 'filtrados' => 'filtered', 'seleccionados' => 'selected', 'all' => 'all', 'filtered' => 'filtered', 'selected' => 'selected'];

    public function columns(Request $request): JsonResponse
    {
        $f = ListController::filtersFrom($this->filters($request));

        return response()->json([
            'groups' => collect(self::GROUPS)->map(fn ($label, $id) => ['id' => $id, 'label' => $label])->values(),
            'columns' => collect(self::COLUMNS)->map(fn ($c, $id) => ['id' => $id, 'label' => $c['label'], 'group' => $c['group'], 'design' => true, 'default' => true])->values(),
            'formats' => [
                ['id' => 'xlsx', 'label' => 'Excel', 'ext' => '.xlsx', 'help' => 'Libro de Excel'],
                ['id' => 'csv', 'label' => 'CSV', 'ext' => '.csv', 'help' => 'Texto separado por comas (UTF-8)'],
            ],
            'filename' => $this->defaultName(),
            'counts' => [
                'all' => Task::count(),
                'filtered' => ListController::hasFilters($f) ? ListController::filtered($f, $request->user(), false)->count() : null,
            ],
        ]);
    }

    public function export(Request $request)
    {
        $data = $request->validate([
            'scope' => 'required|in:' . implode(',', array_keys(self::SCOPES)),
            'format' => 'required|in:csv,xlsx',
            'columns' => 'required|array|min:1',
            'columns.*' => 'string|max:60',
            'ids' => 'nullable',
            'filename' => 'nullable|string|max:120',
        ], [
            'columns.required' => 'Elige al menos una columna.',
            'columns.min' => 'Elige al menos una columna.',
            'format.in' => 'Formato no disponible: usa Excel o CSV.',
        ]);

        $columns = array_values(array_filter(array_keys(self::COLUMNS), fn ($id) => in_array($id, $data['columns'], true)));
        if (! $columns) {
            return response()->json(['message' => 'Elige al menos una columna.', 'errors' => ['columns' => ['Elige al menos una columna.']]], 422);
        }

        $scope = self::SCOPES[$data['scope']];
        if ($scope === 'selected') {
            $ids = $this->parseIds($data['ids'] ?? null);
            if (! $ids) {
                return response()->json(['message' => 'No hay tareas seleccionadas.', 'errors' => ['ids' => ['No hay tareas seleccionadas.']]], 422);
            }
            $query = TaskRow::query(true)->whereIn('tasks.id', $ids);
        } elseif ($scope === 'filtered') {
            $query = ListController::filtered(ListController::filtersFrom($this->filters($request)), $request->user());
        } else {
            $query = TaskRow::query();
        }

        $tasks = $query->orderByDesc('tasks.id')->limit(ListController::MAX_ROWS * 4)->get();
        $emailIds = TaskRow::emailTaskIds($tasks);
        $rows = $tasks->map(fn (Task $t) => $this->line(ListController::row($t, $emailIds), $columns))->all();
        $headings = array_map(fn ($id) => self::COLUMNS[$id]['label'], $columns);
        $name = $this->filename($data['filename'] ?? '') . '.' . $data['format'];

        $export = new class($headings, $rows) implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithCustomCsvSettings {
            public function __construct(private array $headings, private array $rows)
            {
            }

            public function array(): array
            {
                return $this->rows;
            }

            public function headings(): array
            {
                return $this->headings;
            }

            public function title(): string
            {
                return 'Tareas';
            }

            public function getCsvSettings(): array
            {
                return ['use_bom' => true, 'delimiter' => ','];
            }
        };

        return Excel::download($export, $name, $data['format'] === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX);
    }

    private function line(array $r, array $columns): array
    {
        $values = [
            'folio' => $r['folio'],
            'title' => $r['title'],
            'type' => $r['type_label'],
            'priority' => $r['priority_label'],
            'status' => $r['status_label'] . ($r['deleted'] ? ' · ' . $r['deleted_label'] : ''),
            'description' => $r['description'],
            'due_at' => $r['due_label'],
            'created_at' => $r['created_label'],
            'closed_at' => $r['closed_label'],
            'owner' => $r['owner_label'],
            'origin' => $r['origin_label'],
            'related' => $r['related_text'],
        ];

        return array_map(fn ($id) => $values[$id] ?? null, $columns);
    }

    /** Filtros de la hoja: filters[...] (objeto) o JSON en texto. */
    private function filters(Request $request): array
    {
        $f = $request->input('filters', []);
        if (is_string($f)) {
            $decoded = json_decode($f, true);
            if (is_array($decoded)) {
                $f = $decoded;
            } else {
                parse_str($f, $parsed);
                $f = $parsed;
            }
        }

        return is_array($f) ? $f : [];
    }

    /** @return int[] */
    private function parseIds($raw): array
    {
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }

        return array_values(array_unique(array_filter(array_map('intval', (array) $raw), fn ($i) => $i > 0)));
    }

    private function defaultName(): string
    {
        return 'tareas_' . now()->format('Y-m-d');
    }

    private function filename(string $name): string
    {
        $name = Str::slug(preg_replace('/\.(xlsx|csv)$/i', '', trim($name)), '_');

        return $name !== '' ? $name : $this->defaultName();
    }
}
