<?php

namespace App\Http\Controllers\Backend\ClientsV2;

use App\Http\Controllers\Controller;
use App\Models\AdVisit;
use App\Models\Audience;
use App\Models\AudienceMember;
use App\Models\Customer;
use App\Models\Tag;
use App\Services\AudienceMembership;
use App\Services\Customers\ClientListQuery;
use App\Services\LeadService;
use App\Support\ClientCatalogs;
use App\Support\SapAudiencesUi;
use App\Support\TrafficChannel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Clientes — vista SAP (v2): Vista general «Índice de clientes» (VentasCRM-clients.dc.html, pantalla
 * listado). La página se pinta vacía y la hoja (SAP.Grid) pide sus filas a data(): paginación,
 * orden, búsqueda y filtros del lado del servidor (ClientListQuery). Edición en celda de Cliente,
 * RFC y Estado (saveCells), acciones en lote (estado y etiquetas) y «Exportar a Excel» con los
 * mismos filtros y las columnas visibles.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'clients-v2';

    public const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];
    public const PER_PAGE_DEFAULT = 20;
    public const PER_PAGE_MAX = 5000;

    /** Patrón del diseño (M.validate): 12 (moral) o 13 (física) caracteres. */
    public const RFC_PATTERN = '/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/iu';
    public const RFC_MESSAGE = 'El RFC debe tener 12 (moral) o 13 (física) caracteres.';

    public function __construct(private ClientListQuery $listQuery)
    {
    }

    public function index(Request $request)
    {
        $calderas = Tag::query()->where('name', 'like', '%calderas%')->orderBy('name')->first();

        return view('admin.clients-v2.index', [
            'gridConfig' => [
                'gridKey' => self::GRID_KEY,
                'columns' => $this->columns(),
                'perPage' => self::PER_PAGE_OPTIONS,
                ...\App\Support\SapGridPrefs::perPageConfig(self::GRID_KEY, self::PER_PAGE_DEFAULT),
                'canEdit' => $this->can('clients', 'edit'),
                'canCreate' => $this->can('clients', 'create'),
                'canDelete' => $this->can('clients', 'delete'),
                'canQuote' => Route::has('admin.quotes.create') && $this->can('quotes', 'create'),
                'filters' => $this->filterDefs(),
                'variants' => $this->variants($calderas),
                'tones' => ClientCatalogs::TONES,
                'urls' => [
                    'data' => route('admin.clients-v2.data'),
                    'save' => route('admin.clients-v2.cells'),
                    'export' => route('admin.clients-v2.export'),
                    'bulkStatus' => route('admin.clients-v2.bulk.status'),
                    'bulkTags' => route('admin.clients-v2.bulk.tags'),
                    'layouts' => route('admin.clients-v2.layouts.index'),
                    'f4' => route('admin.clients-v2.f4', ['entity' => '__ENTITY__']),
                    'show' => self::fichaUrl('__ID__'),
                    'create' => self::createUrl(),
                    'quote' => Route::has('admin.quotes.create') ? route('admin.quotes.create') : null,
                    'classic' => route('admin.clients.index', ['clasica' => 1]),
                ],
                'initialQuery' => array_filter($request->only(['q', 'status', 'tag', 'channel']), fn ($v) => is_scalar($v) && $v !== ''),
                'initialVariant' => (string) $request->query('variante', ''),
            ],
        ]);
    }

    public static function fichaUrl(int|string $id): string
    {
        return rtrim(route('admin.clients-v2.index'), '/') . '/' . $id;
    }

    public static function createUrl(array $query = []): string
    {
        $base = Route::has('admin.clients-v2.create') ? route('admin.clients-v2.create') : url('/admin/clientes-v2/nuevo');

        return $query ? $base . '?' . http_build_query($query) : $base;
    }

    public function data(Request $request): JsonResponse
    {
        $query = $this->listQuery->build($request);
        $total = (clone $query)->toBase()->getCountForPagination();

        $this->listQuery->applySort($query, $request);

        $perPage = $this->perPage($request);
        $lastPage = max(1, (int) ceil($total / max(1, $perPage)));
        $page = min(max(1, (int) $request->input('page', 1)), $lastPage);

        $customers = $query->skip(($page - 1) * $perPage)->take($perPage)->get();

        return response()->json([
            'rows' => $this->rows($customers->all()),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'totals' => ['count' => $total],
        ]);
    }

    /** @param Customer[] $customers */
    private function rows(array $customers): array
    {
        $ids = array_map(fn ($c) => $c->id, $customers);
        $cities = ClientListQuery::citiesFor($ids);
        $tags = ClientListQuery::tagsFor($ids);
        $audiences = SapAudiencesUi::enabled() ? ClientListQuery::audiencesFor($ids) : [];

        return array_map(function (Customer $c) use ($cities, $tags, $audiences) {
            [$stLabel, $tone] = ClientCatalogs::statusChip($c->status);
            $company = trim((string) $c->company);
            $name = $c->fullName();
            $ctags = $tags[$c->id] ?? [];
            $auds = collect($audiences[$c->id] ?? []);
            $manual = $auds->where('manual', true)->sortBy('id');

            return [
                'id' => $c->id,
                'company' => $company,
                'name' => $name,
                'label' => $company !== '' ? $company : $name,
                'sku' => $company !== '' ? $company : $name,
                'contact' => implode(' · ', array_filter([trim((string) $c->email), trim((string) $c->phone)], fn ($x) => $x !== '')),
                'email' => (string) $c->email,
                'phone' => (string) $c->phone,
                'rfc' => (string) $c->rfc,
                'tags' => implode(', ', array_column($ctags, 'name')),
                'tag_ids' => collect($ctags)->sortBy('id')->implode('id', ','),
                'tag_names' => (object) array_column($ctags, 'name', 'id'),
                'tipo' => (string) $c->tipo_persona,
                'tipo_label' => ClientCatalogs::TIPO_PERSONA[$c->tipo_persona] ?? '',
                'city' => $cities[$c->id] ?? '',
                'website' => (string) $c->website,
                'audiences' => $auds->implode('name', ', '),
                // La celda edita solo las personalizadas; las que se arman con reglas se ven, pero no se quitan aquí.
                'audience_ids' => $manual->implode('id', ','),
                'audience_names' => (object) $manual->pluck('name', 'id')->all(),
                'audience_fixed' => $auds->where('manual', false)->pluck('name')->values()->all(),
                'channel' => (string) $c->channel,
                'channel_label' => (string) $c->channel_label,
                'status' => (string) $c->status,
                'status_label' => $stLabel,
                'status_tone' => $tone,
                'url' => self::fichaUrl($c->id),
            ];
        }, $customers);
    }

    /**
     * Guardar de la hoja: {changes:[{id, field, value}]} con field ∈ name|rfc|tags|website|audiences|channel|status.
     * Responde 200 con {results:[{id, field, ok, error?}]} (errores por celda, como el editor en lote).
     */
    public function saveCells(Request $request): JsonResponse
    {
        $request->validate([
            'changes' => ['required', 'array', 'min:1', 'max:500'],
            'changes.*.id' => ['required', 'integer'],
            'changes.*.field' => ['required', 'string'],
        ]);

        $byCustomer = [];
        foreach ($request->input('changes') as $ch) {
            $byCustomer[(int) $ch['id']][] = ['field' => (string) $ch['field'], 'value' => $ch['value'] ?? null, 'from' => $ch['from'] ?? null];
        }

        $results = [];
        $customers = Customer::whereIn('id', array_keys($byCustomer))->get()->keyBy('id');
        foreach ($byCustomer as $id => $changes) {
            $customer = $customers->get($id);
            if (!$customer) {
                foreach ($changes as $ch) {
                    $results[] = ['id' => $id, 'field' => $ch['field'], 'ok' => false, 'error' => 'El cliente ya no existe.'];
                }
                continue;
            }
            $okFields = [];
            foreach ($changes as $ch) {
                $error = match ($ch['field']) {
                    'audiences' => $this->saveAudiences($customer, $ch['value'], $ch['from']),
                    'tags' => $this->saveTags($customer, $ch['value'], $ch['from']),
                    default => $this->applyCell($customer, $ch['field'], $ch['value']),
                };
                $results[] = ['id' => $id, 'field' => $ch['field'], 'ok' => $error === null] + ($error ? ['error' => $error] : []);
                if ($error === null) {
                    $okFields[] = $ch['field'];
                }
            }
            if ($okFields && $customer->isDirty()) {
                $customer->save();
            }
        }

        $ok = count(array_filter($results, fn ($r) => $r['ok']));

        return response()->json(['ok' => $ok === count($results), 'saved' => $ok, 'results' => $results]);
    }

    private static function canEditAudiences(): bool
    {
        return SapAudiencesUi::enabled() && AudienceMember::supportsCustomers() && (bool) auth()->user()?->hasPermission('audiences', 'edit');
    }

    /** «3,8» antes y después → [ids que se agregan, ids que se quitan]: lo que otra persona cambió en medio se respeta. */
    private static function multiDiff($value, $from): array
    {
        $ids = fn ($v) => array_values(array_unique(array_filter(array_map('intval', explode(',', is_scalar($v) ? (string) $v : '')))));

        return [array_values(array_diff($ids($value), $ids($from))), array_values(array_diff($ids($from), $ids($value)))];
    }

    private function saveTags(Customer $customer, $value, $from): ?string
    {
        [$add, $remove] = self::multiDiff($value, $from);
        if (count($add) !== Tag::whereIn('id', $add)->count()) {
            return 'Una de las etiquetas ya no existe. Vuelve a elegir.';
        }
        if ($remove) {
            $customer->tags()->detach($remove);
        }
        $customer->tags()->syncWithoutDetaching($add);

        return null;
    }

    /** Audiencias personalizadas del cliente. */
    private function saveAudiences(Customer $customer, $value, $from): ?string
    {
        if (!self::canEditAudiences()) {
            return 'Tu rol no puede cambiar audiencias.';
        }
        [$add, $remove] = self::multiDiff($value, $from);
        if (count($add) !== Audience::query()->manual()->whereIn('id', $add)->count()) {
            return 'Una de las audiencias ya no existe o se arma con reglas. Vuelve a elegir.';
        }
        AudienceMembership::changeCustomer((int) $customer->id, $add, $remove, 'lista_clientes', auth()->user());

        return null;
    }

    /** Aplica (sin guardar) un valor de celda; devuelve el mensaje de error o null. */
    private function applyCell(Customer $customer, string $field, $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        switch ($field) {
            case 'name':
                if ($value === '') {
                    return 'El nombre completo es obligatorio.';
                }
                if (mb_strlen($value) > 200) {
                    return 'El nombre completo admite hasta 200 caracteres.';
                }
                // Igual que el controlador clásico: la primera palabra es el nombre y el resto los apellidos.
                $parts = explode(' ', preg_replace('/\s+/u', ' ', $value), 2);
                $customer->first_name = $parts[0];
                $customer->last_name = $parts[1] ?? '';

                return null;
            case 'channel':
                if (!AdVisit::supportsChannel() || ($value !== '' && !isset(TrafficChannel::all()[$value]))) {
                    return 'Elige una opción de «Llegó por».';
                }
                TrafficChannel::correct($customer, $value);

                return null;
            case 'rfc':
                if ($value === '') {
                    $customer->rfc = null;

                    return null;
                }
                $value = mb_strtoupper($value);
                if (!preg_match(self::RFC_PATTERN, $value)) {
                    return self::RFC_MESSAGE;
                }
                $customer->rfc = $value;

                return null;
            case 'website':
                // Misma regla que la ficha: «empresa.com» se guarda como https://empresa.com; vacío lo borra.
                $web = LeadService::normalizeWebsite($value);
                if ($value !== '' && ($web === null || mb_strlen($value) > 240)) {
                    return 'El sitio web no parece una dirección válida (ej. www.empresa.com).';
                }
                $customer->website = $web;

                return null;
            case 'status':
                if (!isset(ClientCatalogs::STATUS[$value])) {
                    return 'Elige Activo, Inactivo o Suspendido.';
                }
                $customer->status = $value;

                return null;
        }

        return 'Esta columna no se edita en la hoja.';
    }

    /** Cambiar estado (lote): {ids[], status}. */
    public function bulkStatus(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:5000'],
            'ids.*' => ['integer'],
            'status' => ['required', 'string', 'in:' . implode(',', array_keys(ClientCatalogs::STATUS))],
        ], ['status.in' => 'Elige Activo, Inactivo o Suspendido.']);

        $n = 0;
        Customer::whereIn('id', $data['ids'])->get()->each(function (Customer $c) use ($data, &$n) {
            if ($c->status !== $data['status']) {
                $c->status = $data['status'];
                $c->save();
            }
            $n++;
        });

        return response()->json(['ok' => true, 'updated' => $n, 'status' => $data['status'], 'label' => ClientCatalogs::statusLabel($data['status'])]);
    }

    /** Asignar etiqueta (lote): {ids[], tag_ids[]} → agrega las etiquetas sin quitar las que ya tienen. */
    public function bulkTags(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:5000'],
            'ids.*' => ['integer'],
            'tag_ids' => ['required', 'array', 'min:1', 'max:50'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
        ], ['tag_ids.required' => 'Elige al menos una etiqueta.']);

        $n = 0;
        Customer::whereIn('id', $data['ids'])->get()->each(function (Customer $c) use ($data, &$n) {
            $c->tags()->syncWithoutDetaching($data['tag_ids']);
            $n++;
        });
        $names = Tag::whereIn('id', $data['tag_ids'])->orderBy('name')->pluck('name')->all();

        return response()->json(['ok' => true, 'updated' => $n, 'tags' => $names]);
    }

    /** Exportar a Excel: mismos filtros y orden que la hoja, columnas visibles (cols[]) en su orden. */
    public function export(Request $request)
    {
        $defs = collect($this->columns())->keyBy('key');
        $cols = array_values(array_filter((array) $request->input('cols', []), fn ($k) => is_string($k) && $defs->has($k)));
        if (!$cols) {
            $cols = $defs->filter(fn ($c) => $c['visible'])->keys()->all();
        }

        $query = $this->listQuery->build($request);
        $this->listQuery->applySort($query, $request);
        $customers = $query->limit(20000)->get()->all();

        $rows = [];
        foreach (array_chunk($customers, 500) as $chunk) {
            foreach ($this->rows($chunk) as $r) {
                $rows[] = array_map(fn ($k) => match ($k) {
                    'status' => $r['status_label'],
                    'tipo' => $r['tipo_label'],
                    'channel' => $r['channel_label'],
                    default => (string) ($r[$k] ?? ''),
                }, $cols);
            }
        }
        $headings = array_map(fn ($k) => $defs[$k]['title'], $cols);

        $export = new class($headings, $rows) implements FromArray, WithHeadings, WithTitle, ShouldAutoSize {
            public function __construct(private array $h, private array $r)
            {
            }

            public function array(): array
            {
                return $this->r;
            }

            public function headings(): array
            {
                return $this->h;
            }

            public function title(): string
            {
                return 'Clientes';
            }
        };

        return Excel::download($export, 'clientes_hoja_' . now()->format('Y-m-d') . '.xlsx');
    }

    // ── Catálogos que comparte el JS de la hoja ──────────────────────────────

    public function columns(): array
    {
        // Orden, encabezados y visibilidad de M.cols del diseño (shCap: «EMPRESA» → «Empresa», RFC se queda).
        $cols = [
            ['key' => 'company', 'label' => 'Empresa', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 220],
            ['key' => 'name', 'label' => 'Cliente', 'type' => 'text', 'editable' => true, 'required' => true, 'width' => 190],
            ['key' => 'contact', 'label' => 'Contacto', 'type' => 'text', 'width' => 260],
            ['key' => 'rfc', 'label' => 'RFC', 'type' => 'text', 'editable' => true, 'width' => 118],
            ['key' => 'tags', 'label' => 'Etiqueta', 'type' => 'multi', 'editable' => true, 'visible' => false, 'width' => 150,
                'valueKey' => 'tag_ids', 'namesKey' => 'tag_names', 'f4Url' => route('admin.clients-v2.f4', ['entity' => 'tags'])],
            ['key' => 'tipo', 'label' => 'Persona', 'type' => 'enum', 'visible' => false, 'width' => 80, 'labelKey' => 'tipo_label',
                'options' => self::options(ClientCatalogs::TIPO_PERSONA)],
            ['key' => 'city', 'label' => 'Ciudad', 'type' => 'text', 'visible' => false, 'width' => 170],
            ['key' => 'website', 'label' => 'Sitio web', 'type' => 'text', 'editable' => true, 'visible' => false, 'width' => 190],
            ['key' => 'audiences', 'label' => 'Audiencias', 'type' => 'multi', 'editable' => self::canEditAudiences(), 'visible' => false, 'sortable' => false, 'width' => 200,
                'valueKey' => 'audience_ids', 'namesKey' => 'audience_names', 'fixedKey' => 'audience_fixed', 'fixedLabel' => 'También está por reglas en',
                'f4Url' => route('admin.clients-v2.f4', ['entity' => 'audiences'])],
            ['key' => 'channel', 'label' => 'Llegó por', 'type' => 'enum', 'editable' => true, 'width' => 140, 'labelKey' => 'channel_label', 'options' => TrafficChannel::options()],
            ['key' => 'status', 'label' => 'Estado', 'type' => 'enum', 'editable' => true, 'width' => 96, 'labelKey' => 'status_label',
                'options' => array_map(fn ($k) => ['value' => $k, 'label' => ClientCatalogs::STATUS[$k][0], 'tone' => ClientCatalogs::STATUS[$k][1]], array_keys(ClientCatalogs::STATUS))],
        ];

        if (!SapAudiencesUi::enabled()) {
            $cols = array_values(array_filter($cols, fn ($c) => $c['key'] !== 'audiences'));
        }
        if (!AdVisit::supportsChannel()) {
            $cols = array_values(array_filter($cols, fn ($c) => $c['key'] !== 'channel'));
        }

        return array_map(fn ($c) => $c + ['title' => $c['label'], 'editable' => false, 'sortable' => true, 'filterable' => true, 'frozen' => false, 'sum' => false, 'required' => false, 'visible' => true], $cols);
    }

    /** Filtros del diseño (M.filters): Buscar, Estado, Etiqueta y Llegó por. */
    private function filterDefs(): array
    {
        return [
            ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por empresa, nombre, correo, teléfono o RFC…'],
            ['key' => 'status', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => array_map(fn ($k) => ['value' => $k, 'label' => ClientCatalogs::STATUS[$k][0]], array_keys(ClientCatalogs::STATUS))],
            ['key' => 'tag', 'label' => 'Etiqueta', 'all' => 'Todas las etiquetas', 'options' => Tag::query()->orderBy('name')->get(['id', 'name'])->map(fn ($t) => ['value' => (string) $t->id, 'label' => $t->name])->all()],
            ...(AdVisit::supportsChannel() ? [['key' => 'channel', 'label' => 'Llegó por', 'all' => 'Llegó por: todos', 'options' => TrafficChannel::options()]] : []),
        ];
    }

    /** Variantes del diseño (M.variants); «Clientes de calderas» solo si existe una etiqueta «Calderas». */
    private function variants(?Tag $calderas): array
    {
        $out = [
            ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todos los clientes', 'query' => new \stdClass()],
            ['slug' => 'activos', 'name' => 'Activos', 'desc' => 'Clientes con estado Activo', 'query' => ['status' => 'active']],
        ];
        if ($calderas) {
            $out[] = ['slug' => 'calderas', 'name' => 'Clientes de calderas', 'desc' => 'Etiqueta ' . $calderas->name, 'query' => ['tag' => (string) $calderas->id]];
        }
        $out[] = ['slug' => 'suspendidos', 'name' => 'Suspendidos', 'desc' => 'Revisar cobranza', 'query' => ['status' => 'suspended']];

        return $out;
    }

    private static function options(array $map): array
    {
        $out = [];
        foreach ($map as $value => $label) {
            $out[] = ['value' => (string) $value, 'label' => $label];
        }

        return $out;
    }

    private function perPage(Request $request): int
    {
        $v = $request->input('per_page');
        if ($v === 'all') {
            return self::PER_PAGE_MAX;
        }
        $n = (int) $v;

        return $n >= 1 ? min($n, self::PER_PAGE_MAX) : self::PER_PAGE_DEFAULT;
    }

    private function can(string $module, string $action): bool
    {
        $user = auth()->user();

        return $user && method_exists($user, 'hasPermission') && $user->hasPermission($module, $action);
    }
}
