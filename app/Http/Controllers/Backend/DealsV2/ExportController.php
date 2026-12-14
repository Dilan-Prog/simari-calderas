<?php

namespace App\Http\Controllers\Backend\DealsV2;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Support\DealsV2\DealRow;
use App\Support\SapDate;
use Illuminate\Database\Eloquent\Builder;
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
 * Panel «Exportar negocios» de la vista SAP (v2). Alcance Todos / Filtrados / Seleccionados,
 * formato CSV (el del diseño) o XLSX, y las columnas del diseño (Negocio, Monto y cierre,
 * Responsables) más extras apagados por omisión. Los valores salen de DealRow, igual que en pantalla.
 * Los filtros son los del listado (LIST tiene su propia copia de esta lógica).
 */
class ExportController extends Controller
{
    public const GROUPS = [
        'negocio' => 'Negocio',
        'monto' => 'Monto y cierre',
        'responsables' => 'Responsables',
    ];

    /**
     * Catálogo en el orden del archivo. design = columna del diseño; default = marcada al abrir
     * (el diseño marca el primer grupo).
     */
    public const COLUMNS = [
        'folio' => ['label' => 'Folio', 'group' => 'negocio', 'design' => true, 'default' => true],
        'name' => ['label' => 'Nombre', 'group' => 'negocio', 'design' => true, 'default' => true],
        'pipeline' => ['label' => 'Pipeline', 'group' => 'negocio', 'design' => true, 'default' => true],
        'stage' => ['label' => 'Etapa', 'group' => 'negocio', 'design' => true, 'default' => true],
        'status' => ['label' => 'Estado', 'group' => 'negocio', 'design' => true, 'default' => true],
        'source' => ['label' => 'Origen', 'group' => 'negocio', 'design' => true, 'default' => true],
        'probability' => ['label' => 'Probabilidad', 'group' => 'negocio'],
        'days_in_stage' => ['label' => 'Días en etapa', 'group' => 'negocio'],
        'lost_reason' => ['label' => 'Motivo de pérdida', 'group' => 'negocio'],
        'tags' => ['label' => 'Etiquetas', 'group' => 'negocio'],
        'created_at' => ['label' => 'Creado', 'group' => 'negocio'],
        'amount' => ['label' => 'Monto', 'group' => 'monto', 'design' => true],
        'currency' => ['label' => 'Moneda', 'group' => 'monto', 'design' => true],
        'expected_close_date' => ['label' => 'Fecha de cierre esperada', 'group' => 'monto', 'design' => true],
        'weighted' => ['label' => 'Ponderado', 'group' => 'monto'],
        'closed_at' => ['label' => 'Cerrado', 'group' => 'monto'],
        'owner' => ['label' => 'Propietario', 'group' => 'responsables', 'design' => true],
        'customer' => ['label' => 'Cliente/Empresa', 'group' => 'responsables', 'design' => true],
        'contact' => ['label' => 'Contacto', 'group' => 'responsables'],
        'email' => ['label' => 'Correo', 'group' => 'responsables'],
        'phone' => ['label' => 'Teléfono', 'group' => 'responsables'],
    ];

    /** Alcances: los del contrato en español y los del panel de Productos. */
    private const SCOPES = ['todos' => 'all', 'filtrados' => 'filtered', 'seleccionados' => 'selected', 'all' => 'all', 'filtered' => 'filtered', 'selected' => 'selected'];

    public function columns(Request $request): JsonResponse
    {
        $filters = $this->filters($request);

        return response()->json([
            'groups' => collect(self::GROUPS)->map(fn ($label, $id) => ['id' => $id, 'label' => $label])->values(),
            'columns' => collect(self::COLUMNS)->map(fn ($c, $id) => [
                'id' => $id, 'label' => $c['label'], 'group' => $c['group'],
                'design' => ! empty($c['design']), 'default' => ! empty($c['default']),
            ])->values(),
            'formats' => [
                ['id' => 'csv', 'label' => 'CSV', 'ext' => '.csv', 'help' => 'Texto separado por comas (UTF-8)'],
                ['id' => 'xlsx', 'label' => 'Excel', 'ext' => '.xlsx', 'help' => 'Libro de Excel'],
            ],
            'filename' => $this->defaultName(),
            'counts' => [
                'all' => Deal::count(),
                'filtered' => $this->hasFilters($filters) ? $this->filteredQuery($filters)->count() : null,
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
            'format.in' => 'Formato no disponible: usa CSV o Excel.',
        ]);

        $columns = array_values(array_filter(array_keys(self::COLUMNS), fn ($id) => in_array($id, $data['columns'], true)));
        if (! $columns) {
            return response()->json(['message' => 'Elige al menos una columna.', 'errors' => ['columns' => ['Elige al menos una columna.']]], 422);
        }

        $scope = self::SCOPES[$data['scope']];
        $query = DealRow::query();
        if ($scope === 'selected') {
            $ids = $this->parseIds($data['ids'] ?? null);
            if (! $ids) {
                return response()->json(['message' => 'No hay negocios seleccionados.', 'errors' => ['ids' => ['No hay negocios seleccionados.']]], 422);
            }
            $query->whereIn('deals.id', $ids);
        } elseif ($scope === 'filtered') {
            $query = $this->applyFilters($query, $this->filters($request));
        }

        $rows = $query->orderByDesc('deals.id')->get()
            ->map(fn (Deal $d) => $this->line(DealRow::make($d), $columns))->all();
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
                return 'Negocios';
            }

            public function getCsvSettings(): array
            {
                // UTF-8 con BOM para que Excel abra bien los acentos.
                return ['use_bom' => true, 'delimiter' => ','];
            }
        };

        return Excel::download($export, $name, $data['format'] === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX);
    }

    // ── Internos ────────────────────────────────────────────────────────────

    private function line(array $r, array $columns): array
    {
        $values = [
            'folio' => $r['folio'],
            'name' => $r['name'],
            'pipeline' => $r['pipeline'],
            'stage' => $r['stage'],
            'status' => $r['status_label'],
            'source' => $r['source'],
            'probability' => $r['probability'],
            'days_in_stage' => $r['days_in_stage'],
            'lost_reason' => $r['lost_reason'],
            'tags' => collect($r['tags'])->pluck('name')->implode(', '),
            'created_at' => SapDate::d($r['created_at']) ?: null, // DD/MM/AAAA (capa SAP)
            'amount' => $r['amount'],
            'currency' => $r['currency'],
            'expected_close_date' => SapDate::d($r['expected_close_date']) ?: null,
            'weighted' => $r['weighted'],
            'closed_at' => SapDate::d($r['closed_at']) ?: null,
            'owner' => $r['owner'],
            'customer' => $r['customer'],
            'contact' => $r['contact'],
            'email' => $r['contact_email'],
            'phone' => $r['contact_phone'],
        ];

        return array_map(fn ($id) => $values[$id] ?? null, $columns);
    }

    /** Filtros del listado: llegan como filters[...] (objeto) o como JSON en texto. */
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

    private function hasFilters(array $f): bool
    {
        foreach ($f as $v) {
            if ($v !== null && $v !== '' && $v !== [] && $v !== '0' && $v !== false && $v !== 0) {
                return true;
            }
        }

        return false;
    }

    private function filteredQuery(array $f): Builder
    {
        return $this->applyFilters(Deal::query(), $f);
    }

    /**
     * Filtros del listado → consulta: pipeline_id, q, owner_id, tag_id, status / include_closed,
     * close_from / close_to, min / max, mine, stalled, closing_this_month.
     * Sin status ni include_closed se exportan solo los abiertos (como el listado).
     */
    private function applyFilters(Builder $q, array $f): Builder
    {
        $on = fn ($k) => isset($f[$k]) && filter_var($f[$k], FILTER_VALIDATE_BOOLEAN);
        $val = fn ($k) => isset($f[$k]) && $f[$k] !== '' && $f[$k] !== null ? $f[$k] : null;

        if ($v = $val('pipeline_id')) {
            $q->where('deals.pipeline_id', (int) $v);
        }
        if ($v = $val('stage_id')) {
            $q->where('deals.pipeline_stage_id', (int) $v);
        }
        if ($v = $val('q')) {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], trim((string) $v)) . '%';
            $q->where(fn ($w) => $w->where('deals.folio', 'like', $like)->orWhere('deals.name', 'like', $like)
                ->orWhere('deals.company_snapshot', 'like', $like)->orWhere('deals.contact_snapshot_name', 'like', $like)
                ->orWhereHas('customer', fn ($c) => $c->where('company', 'like', $like)->orWhere('first_name', 'like', $like)->orWhere('last_name', 'like', $like)));
        }
        if ($v = $val('owner_id')) {
            $q->where('deals.owner_id', (int) $v);
        }
        if ($on('mine')) {
            $q->where('deals.owner_id', (int) auth()->id());
        }
        if ($v = $val('tag_id')) {
            $q->whereHas('tags', fn ($t) => $t->where('tags.id', (int) $v));
        }
        $status = $val('status');
        if (in_array($status, ['open', 'won', 'lost'], true)) {
            $q->where('deals.status', $status);
        } elseif (! $on('include_closed') && $status !== 'all') {
            $q->where('deals.status', 'open');
        }
        if ($v = $val('close_from')) {
            $q->whereDate('deals.expected_close_date', '>=', $v);
        }
        if ($v = $val('close_to')) {
            $q->whereDate('deals.expected_close_date', '<=', $v);
        }
        if (($v = $val('min')) !== null && is_numeric($v)) {
            $q->where('deals.amount', '>=', (float) $v);
        }
        if (($v = $val('max')) !== null && is_numeric($v)) {
            $q->where('deals.amount', '<=', (float) $v);
        }
        if ($on('closing_this_month')) {
            $q->where('deals.status', 'open')
                ->whereBetween('deals.expected_close_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()]);
        }
        if ($on('stalled')) {
            // Misma regla que DealRow: días desde el último movimiento (o el alta) ≥ umbral.
            $limit = now()->startOfDay()->subDays(DealRow::stalledDays())->addDay();
            $q->where('deals.status', 'open')
                ->whereRaw('coalesce((select max(h.moved_at) from deal_stage_history h where h.deal_id = deals.id), deals.created_at) < ?', [$limit]);
        }

        return $q;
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
        return 'negocios_' . now()->format('Y-m-d');
    }

    private function filename(string $name): string
    {
        $name = Str::slug(preg_replace('/\.(xlsx|csv)$/i', '', trim($name)), '_');

        return $name !== '' ? $name : $this->defaultName();
    }
}
