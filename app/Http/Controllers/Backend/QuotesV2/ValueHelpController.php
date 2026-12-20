<?php

namespace App\Http\Controllers\Backend\QuotesV2;

use App\Http\Controllers\Backend\ClientManageController;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Products;
use App\Models\ServicePage;
use App\Models\ServiceType;
use App\Models\User;
use App\Services\Quotes\QuoteV2Presenter;
use App\Support\QuoteCatalogs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ayuda de valores F4 («lupa») de Cotizaciones v2, mismo formato que ProductsV2\ValueHelpController para
 * que la abra SAP.f4 (sap-f4.js): GET {entity} → {columns, rows, meta, createFields?, editUrl?, toggleUrl?, deleteUrl?}.
 * Las listas fijas llevan columna «Clave». La búsqueda y el orden se hacen en el navegador, salvo
 * `materials` y `customers`, que filtran en el servidor con ?q= (catálogos grandes).
 * POST customers → «Crear cliente» (reusa ClientManageController::store, mismas reglas).
 */
class ValueHelpController extends Controller
{
    public const ENTITIES = [
        'customers', 'currencies', 'warranties', 'payment-terms', 'tax-regimes', 'cfdi-uses', 'sat-payment-methods', 'sat-payment-forms',
        'isr-rates', 'addresses', 'contacts', 'deals', 'carriers', 'shipping-methods', 'service-types', 'technicians',
        'projects', 'materials', 'service-pages', 'warehouses', 'quote-origins',
    ];

    public function index(Request $request, string $entity): JsonResponse
    {
        abort_unless(in_array($entity, self::ENTITIES, true), 404);

        $data = match ($entity) {
            'customers' => $this->customers($request),
            'currencies' => $this->currencies(),
            'warranties' => $this->warranties($request),
            'payment-terms' => $this->paymentTerms($request),
            // Catálogos editables (19 dic 2026): Crear / Editar / Activar-Desactivar / Eliminar desde la lupa.
            'tax-regimes', 'cfdi-uses', 'sat-payment-methods', 'sat-payment-forms', 'isr-rates', 'carriers', 'shipping-methods'
                => \App\Support\SapCatalog::f4($entity, $request),
            'addresses' => $this->addresses($request),
            'contacts' => $this->contacts($request),
            'deals' => $this->deals($request),
            'service-types' => $this->serviceTypes($request),
            'technicians' => $this->technicians($request),
            'projects' => $this->projects($request),
            'materials' => $this->materials($request),
            'service-pages' => $this->servicePages(),
            'warehouses' => $this->warehouses($request),
            'quote-origins' => $this->quoteOrigins($request),
        };
        $data['meta'] = array_merge(['title' => self::TITLES[$entity] ?? 'Seleccionar'], $data['meta'] ?? []);
        // Registros que viven en otro módulo: la barra dice dónde se crean y editan (en vez del texto genérico).
        if (isset(self::MANAGED_ELSEWHERE[$entity])) {
            $why = self::MANAGED_ELSEWHERE[$entity];
            $data['meta']['locked'] = ($data['meta']['locked'] ?? []) + ['new' => $why, 'edit' => $why, 'toggle' => $why];
        }

        return response()->json($data);
    }

    private const MANAGED_ELSEWHERE = [
        'customers' => 'Los clientes se editan en Ventas › Clientes (aquí solo el alta rápida).',
        'contacts' => 'Los contactos se agregan y editan en la ficha del cliente (Ventas › Clientes).',
        'deals' => 'Los negocios se crean y editan en CRM › Embudo de venta.',
        'technicians' => 'Los técnicos son usuarios del sistema: se dan de alta en Configuración › Usuarios.',
        'materials' => 'Los materiales son productos y servicios: se crean y editan en Ecommerce › Productos.',
        'service-pages' => 'Los servicios se crean y editan en Ecommerce › Servicios.',
    ];

    private const TITLES = [
        'customers' => 'Seleccionar cliente', 'currencies' => 'Seleccionar moneda', 'warranties' => 'Seleccionar garantía',
        'payment-terms' => 'Seleccionar forma de pago',
        'tax-regimes' => 'Seleccionar régimen fiscal', 'cfdi-uses' => 'Seleccionar uso del CFDI',
        'sat-payment-methods' => 'Seleccionar método de pago', 'sat-payment-forms' => 'Seleccionar forma de pago',
        'isr-rates' => 'Seleccionar retención de ISR', 'addresses' => 'Seleccionar dirección', 'contacts' => 'Seleccionar contacto',
        'deals' => 'Seleccionar negocio abierto', 'carriers' => 'Seleccionar paquetería', 'shipping-methods' => 'Seleccionar método de envío',
        'service-types' => 'Seleccionar tipo de servicio', 'technicians' => 'Seleccionar técnico', 'projects' => 'Seleccionar proyecto',
        'materials' => 'Seleccionar material', 'service-pages' => 'Seleccionar Servicio ID',
        'warehouses' => 'Seleccionar almacén', 'quote-origins' => 'Seleccionar origen de la cotización',
    ];

    /**
     * Origen de la cotización (pestaña Seguimiento) con Crear / Editar / Activar-Desactivar / Eliminar.
     * El id de la fila es el id del origen (quotes.quote_origin_id); la etiqueta es «ORG-### · Nombre».
     */
    private function quoteOrigins(Request $request): array
    {
        if (! \App\Models\QuoteOrigin::tableExists()) {
            return ['columns' => [], 'rows' => []];
        }
        $counts = QuoteOriginController::counts();
        $rows = \App\Models\QuoteOrigin::query()->ordered()->get()
            ->map(fn ($o) => QuoteOriginController::row($o, $counts[$o->id] ?? 0))->values();
        $canEdit = QuoteOriginController::canManage($request->user());
        $args = ['origin' => 0];

        return array_filter([
            'columns' => [
                ['key' => 'code', 'label' => 'ID', 'mono' => true, 'width' => '84px'],
                ['key' => 'name', 'label' => 'Origen'],
                ['key' => 'group', 'label' => 'Grupo', 'width' => '110px'],
                ['key' => 'description', 'label' => 'Descripción'],
                ['key' => 'quotes', 'label' => 'Cotizaciones', 'type' => 'number', 'width' => '104px'],
                ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '92px'],
            ],
            'rows' => $rows,
            'createUrl' => $canEdit ? route('admin.quotes-v2.origins.store') : null,
            'allowCreate' => $canEdit ?: null,
            'meta' => ['noun' => ['origen', 'orígenes'], 'width' => '900px', 'placeholder' => 'Buscar por ID, origen, grupo o descripción…'],
            'editUrl' => $canEdit ? route('admin.quotes-v2.origins.update', $args) : null,
            'toggleUrl' => $canEdit ? route('admin.quotes-v2.origins.toggle', $args) : null,
            'deleteUrl' => $canEdit ? route('admin.quotes-v2.origins.destroy', $args) : null,
            'createFields' => $canEdit ? QuoteOriginController::fields() : null,
            'editFields' => $canEdit ? QuoteOriginController::fields() : null,
        ]);
    }

    /** Lista fija con columna Clave (código) y Descripción. */
    private function fixed(array $map, string $noun, bool $withKey = true): array
    {
        $rows = [];
        foreach ($map as $code => $desc) {
            $rows[] = ['id' => (string) $code, 'label' => $withKey ? ($code . ' · ' . $desc) : $desc, 'code' => (string) $code, 'name' => $desc];
        }

        return [
            'columns' => $withKey
                ? [['key' => 'code', 'label' => 'Clave', 'mono' => true, 'width' => '80px'], ['key' => 'name', 'label' => $noun]]
                : [['key' => 'name', 'label' => $noun]],
            'rows' => $rows,
        ];
    }

    /**
     * Garantía con Crear / Editar / Activar-Desactivar (tabla quote_warranties; si aún no existe, la lista fija).
     * El id de la fila es el TEXTO, que es lo que se guarda en quotes.warranty. Las inactivas vienen al final,
     * en gris (`inactive`), para poder reactivarlas; la ayuda no deja elegirlas.
     */
    private function warranties(Request $request): array
    {
        if (! \App\Models\QuoteWarranty::tableExists()) {
            return $this->fixed(QuoteCatalogs::WARRANTIES, 'Garantía', false);
        }
        $rows = \App\Models\QuoteWarranty::query()->ordered()->get()->map(fn ($w) => WarrantyController::row($w))->values();
        $canEdit = WarrantyController::canManage($request->user());
        $field = ['key' => 'name', 'label' => 'Garantía', 'required' => true, 'maxlength' => WarrantyController::MAX, 'placeholder' => '36 meses'];

        return array_filter([
            'columns' => [
                ['key' => 'name', 'label' => 'Garantía'],
                ['key' => 'origin', 'label' => 'Origen', 'width' => '90px'],
                ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '92px'],
            ],
            'rows' => $rows,
            'createUrl' => $canEdit ? route('admin.quotes-v2.warranties.store') : null,
            'allowCreate' => $canEdit ?: null,
            'meta' => ['noun' => ['garantía', 'garantías']],
            'editUrl' => $canEdit ? route('admin.quotes-v2.warranties.update', ['warranty' => 0]) : null,
            'toggleUrl' => $canEdit ? route('admin.quotes-v2.warranties.toggle', ['warranty' => 0]) : null,
            'deleteUrl' => $canEdit ? route('admin.quotes-v2.warranties.destroy', ['warranty' => 0]) : null,
            'createFields' => $canEdit ? [$field] : null,
            'editFields' => $canEdit ? [$field] : null,
        ]);
    }

    /**
     * Forma de pago con Crear / Editar / Eliminar / Activar-Desactivar (tabla quote_payment_terms; si aún no
     * existe, la lista fija). Igual que warranties(): el id de la fila es el TEXTO, que es lo que se guarda en
     * quotes.payment_terms; cada fila lleva advance_percent para que la cotización llene «Anticipo» al elegirla.
     */
    private function paymentTerms(Request $request): array
    {
        $columns = [
            ['key' => 'name', 'label' => 'Forma de pago'],
            ['key' => 'advance', 'label' => 'Anticipo %', 'type' => 'number', 'width' => '96px'],
        ];
        if (! \App\Models\QuotePaymentTerm::tableExists()) {
            $rows = [];
            foreach (QuoteCatalogs::PAYMENT_TERMS as $name => $adv) {
                $rows[] = ['id' => $name, 'label' => $name, 'name' => $name, 'advance_percent' => $adv, 'advance' => $adv . ' %'];
            }

            return ['columns' => $columns, 'rows' => $rows];
        }
        $rows = \App\Models\QuotePaymentTerm::query()->ordered()->get()->map(fn ($t) => PaymentTermController::row($t))->values();
        $canEdit = PaymentTermController::canManage($request->user());
        $fields = [
            ['key' => 'name', 'label' => 'Forma de pago', 'required' => true, 'maxlength' => PaymentTermController::MAX, 'placeholder' => 'Crédito a 60 días'],
            ['key' => 'advance_percent', 'label' => 'Anticipo %', 'maxlength' => 3, 'placeholder' => '0 a 100', 'numeric' => true],
        ];

        return array_filter([
            'columns' => array_merge($columns, [
                ['key' => 'origin', 'label' => 'Origen', 'width' => '90px'],
                ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '92px'],
            ]),
            'rows' => $rows,
            'createUrl' => $canEdit ? route('admin.quotes-v2.payment-terms.store') : null,
            'allowCreate' => $canEdit ?: null,
            'meta' => ['noun' => ['forma de pago', 'formas de pago']],
            'editUrl' => $canEdit ? route('admin.quotes-v2.payment-terms.update', ['term' => 0]) : null,
            'toggleUrl' => $canEdit ? route('admin.quotes-v2.payment-terms.toggle', ['term' => 0]) : null,
            'deleteUrl' => $canEdit ? route('admin.quotes-v2.payment-terms.destroy', ['term' => 0]) : null,
            'createFields' => $canEdit ? $fields : null,
            'editFields' => $canEdit ? $fields : null,
        ]);
    }

    private function currencies(): array
    {
        $rate = (float) Products::exchangeRate();
        $canRate = \App\Http\Controllers\Backend\SapCatalogController::canEditRate(auth()->user());

        return [
            'columns' => [
                ['key' => 'code', 'label' => 'Código', 'mono' => true, 'width' => '84px'],
                ['key' => 'name', 'label' => 'Moneda'],
                ['key' => 'symbol', 'label' => 'Símbolo', 'width' => '76px'],
                ['key' => 'rate', 'label' => 'Tipo de cambio', 'type' => 'number', 'width' => '150px'],
            ],
            'rows' => [
                ['id' => 'MXN', 'label' => 'MXN · Peso mexicano', 'code' => 'MXN', 'name' => 'Peso mexicano', 'symbol' => '$', 'rate' => '1.00 (base)', 'fx' => 1],
                ['id' => 'USD', 'label' => 'USD · Dólar estadounidense', 'code' => 'USD', 'name' => 'Dólar estadounidense', 'symbol' => 'US$', 'rate' => number_format($rate, 2), 'fx' => $rate],
            ],
            'meta' => array_filter([
                'default' => ['id' => 'MXN', 'label' => 'Usar predeterminada (MXN)'],
                'locked' => array_filter([
                    'new' => 'MXN y USD son las monedas del sistema: validaciones, conversiones y reportes solo conocen esas dos.',
                    'toggle' => 'MXN y USD no se desactivan: las usan cotizaciones, pedidos y finanzas.',
                    'edit' => $canRate ? null : 'Cambiar el tipo de cambio pide permiso de editar en Configuración.',
                ]),
            ]),
            // ✎ en USD: tipo de cambio predeterminado (Configuración › ecommerce.usd_to_mxn_rate) para documentos nuevos.
            'editUrl' => $canRate ? route('admin.sap-catalogs.currency-rate', ['currency' => 0]) : null,
            'editFields' => $canRate ? [['key' => 'fx', 'label' => 'Tipo de cambio (MXN por 1 USD)', 'required' => true, 'maxlength' => 10, 'placeholder' => '17.50']] : null,
        ];
    }

    private function customers(Request $request): array
    {
        $q = trim((string) $request->input('q', ''));
        $query = Customer::query()->with(['customer_addresses' => fn ($a) => $a->orderByDesc('is_default')])->orderBy('company')->orderBy('first_name');
        if ($q !== '') {
            $like = '%' . addcslashes($q, '\%_') . '%';
            $query->where(fn ($w) => $w->where('company', 'like', $like)->orWhere('rfc', 'like', $like)->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like)->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", [$like]));
        }
        $rows = $query->limit(500)->get()->map(function ($c) {
            $addr = $c->customer_addresses->first();
            $status = ['active' => 'Activo', 'inactive' => 'Inactivo', 'suspended' => 'Suspendido'][$c->status] ?? $c->status;

            return array_merge(DocumentController::customerChip($c), [
                'contact' => trim($c->first_name . ' ' . $c->last_name),
                'city' => $addr?->city,
                'status' => $status,
                'inactive' => $c->status !== 'active',
            ]);
        })->values();

        $user = $request->user();

        return [
            'columns' => [
                ['key' => 'label', 'label' => 'Cliente o razón social'],
                ['key' => 'rfc', 'label' => 'RFC', 'mono' => true, 'width' => '130px'],
                ['key' => 'contact', 'label' => 'Contacto'],
                ['key' => 'phone', 'label' => 'Teléfono', 'width' => '120px'],
                ['key' => 'city', 'label' => 'Ciudad', 'width' => '120px'],
                ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '92px'],
            ],
            'rows' => $rows,
            'serverSearch' => true,
            'createFields' => ($user && $user->hasPermission('clients', 'create')) ? [
                ['key' => 'full_name', 'label' => 'Nombre completo', 'required' => true, 'maxlength' => 200],
                ['key' => 'company', 'label' => 'Empresa', 'maxlength' => 150],
                ['key' => 'email', 'label' => 'Correo', 'maxlength' => 150],
                ['key' => 'phone', 'label' => 'Teléfono', 'maxlength' => 30],
                ['key' => 'rfc', 'label' => 'RFC', 'maxlength' => 13],
                ['key' => 'city', 'label' => 'Ciudad', 'maxlength' => 100],
                ['key' => 'state', 'label' => 'Estado', 'maxlength' => 100],
                ['key' => 'postal_code', 'label' => 'C.P.', 'maxlength' => 5],
            ] : null,
            'meta' => ['width' => '960px', 'noun' => ['cliente', 'clientes'], 'placeholder' => 'Buscar por cliente, RFC, contacto o teléfono…'],
        ];
    }

    private function customerId(Request $request): ?int
    {
        return $request->filled('customer_id') ? (int) $request->input('customer_id') : null;
    }

    /** Direcciones del cliente con Crear / Editar / Eliminar (QuoteAddressController, 18 dic 2026). */
    private function addresses(Request $request): array
    {
        $rows = [];
        $cid = $this->customerId($request);
        if ($cid) {
            $rows = DB::table('customer_addresses')->where('customer_id', $cid)->orderByDesc('is_default')->orderBy('id')->get()
                ->map(fn ($a) => QuoteAddressController::row($a))->values()->all();
        }
        $can = $cid && QuoteAddressController::canManage($request->user());
        $args = ['address' => 0];

        return array_filter([
            'columns' => [
                ['key' => 'kind', 'label' => 'Tipo', 'width' => '90px'],
                ['key' => 'line', 'label' => 'Dirección'],
                ['key' => 'city', 'label' => 'Ciudad', 'width' => '160px'],
                ['key' => 'zip', 'label' => 'C.P.', 'mono' => true, 'width' => '70px'],
                ['key' => 'default', 'label' => 'Principal', 'width' => '80px'],
            ],
            'rows' => $rows,
            'meta' => ['noun' => ['dirección', 'direcciones'], 'width' => '900px']
                + ($rows ? [] : ['empty' => $cid ? 'El cliente no tiene direcciones. Agrega una con +.' : 'Elige primero el cliente.']),
            'createUrl' => $can ? route('admin.quotes-v2.addresses.store', ['customer' => $cid]) : null,
            'allowCreate' => $can ?: null,
            'createFields' => $can ? QuoteAddressController::fields() : null,
            'editUrl' => $can ? route('admin.quotes-v2.addresses.update', $args) : null,
            'editFields' => $can ? QuoteAddressController::fields() : null,
            'deleteUrl' => $can ? route('admin.quotes-v2.addresses.destroy', $args) : null,
        ], fn ($v) => $v !== null);
    }

    private function contacts(Request $request): array
    {
        $rows = [];
        if (($cid = $this->customerId($request)) && Schema::hasTable('customer_contacts')) {
            $rows = DB::table('customer_contacts')->where('customer_id', $cid)->orderByDesc('is_primary')->orderBy('sort_order')->get()->map(fn ($c) => [
                'id' => $c->id, 'label' => $c->name, 'name' => $c->name, 'position' => $c->position,
                'email' => $c->email, 'phone' => $c->phone, 'primary' => $c->is_primary ? 'Principal' : '',
            ])->values()->all();
        }

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Contacto'],
                ['key' => 'position', 'label' => 'Puesto', 'width' => '140px'],
                ['key' => 'email', 'label' => 'Correo'],
                ['key' => 'phone', 'label' => 'Teléfono', 'width' => '120px'],
                ['key' => 'primary', 'label' => '', 'width' => '80px'],
            ],
            'rows' => $rows,
        ];
    }

    private function deals(Request $request): array
    {
        $query = \App\Models\Deal::with('stage:id,name')->where('status', 'open')->latest('id')->limit(300);
        if ($cid = $this->customerId($request)) {
            $query->where('customer_id', $cid);
        }
        $rows = $query->get()->map(fn ($d) => [
            'id' => $d->id, 'label' => $d->folio . ' · ' . $d->name, 'folio' => $d->folio, 'name' => $d->name,
            'stage' => optional($d->stage)->name, 'amount' => number_format((float) $d->amount, 2),
        ])->values();

        return [
            'columns' => [
                ['key' => 'folio', 'label' => 'Negocio', 'mono' => true, 'width' => '120px'],
                ['key' => 'name', 'label' => 'Nombre'],
                ['key' => 'stage', 'label' => 'Etapa', 'width' => '140px'],
                ['key' => 'amount', 'label' => 'Importe', 'type' => 'number', 'width' => '120px'],
            ],
            'rows' => $rows,
        ];
    }

    private function projects(Request $request): array
    {
        $query = \App\Models\Project::query()->latest('id')->limit(300);
        if ($cid = $this->customerId($request)) {
            $query->where('customer_id', $cid);
        }
        $rows = $query->get(['id', 'project_number', 'name', 'status'])->map(fn ($p) => [
            'id' => $p->id, 'label' => trim($p->project_number . ' · ' . $p->name, ' ·'),
            'code' => $p->project_number, 'name' => $p->name, 'status' => $p->status,
        ])->values();

        return [
            'columns' => [
                ['key' => 'code', 'label' => 'Proyecto', 'mono' => true, 'width' => '120px'],
                ['key' => 'name', 'label' => 'Nombre'],
                ['key' => 'status', 'label' => 'Estatus', 'width' => '110px'],
            ],
            'rows' => $rows,
            // Crear / Editar proyecto: la forma completa de Proyectos en una ventana grande (embed + popup).
            'meta' => array_filter([
                'noun' => ['proyecto', 'proyectos'],
                'createPage' => $request->user()?->hasPermission('projects', 'create') ? route('admin.projects.create', ['embed' => 1, 'popup' => 1]) : null,
                'editPage' => $request->user()?->hasPermission('projects', 'edit') ? str_replace('/0/', '/__ID__/', route('admin.projects.edit', ['project' => 0, 'embed' => 1, 'popup' => 1])) : null,
                'locked' => ['new' => 'Necesitas permiso para crear proyectos.', 'edit' => 'Necesitas permiso para editar proyectos.'],
            ]),
        ];
    }

    /** Tipo de servicio con Crear / Editar / Activar / Eliminar (decisión D2: Clave en service_types.code). */
    private function serviceTypes(Request $request): array
    {
        $hasCode = Schema::hasColumn('service_types', 'code');
        $counts = Schema::hasTable('services') ? DB::table('services')->whereNotNull('service_type_id')->selectRaw('service_type_id, COUNT(*) c')->groupBy('service_type_id')->pluck('c', 'service_type_id') : collect();
        $rows = ServiceType::query()->orderBy('name')->get()->map(fn ($t) => [
            'id' => $t->id,
            'label' => $t->name,
            'code' => $hasCode ? $t->code : (string) $t->id,
            'name' => $t->name,
            'services' => (int) ($counts[$t->id] ?? 0),
            'status' => $t->is_active ? 'Activo' : 'Inactivo',
            'inactive' => ! $t->is_active,
        ])->values();

        $canEdit = ServiceTypeController::canManage($request->user());

        return array_filter([
            'columns' => [
                ['key' => 'code', 'label' => 'Clave', 'mono' => true, 'width' => '110px'],
                ['key' => 'name', 'label' => 'Tipo de servicio'],
                ['key' => 'services', 'label' => 'Serv. técnicos', 'type' => 'number', 'width' => '110px'],
                ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '92px'],
            ],
            'rows' => $rows,
            'createUrl' => $canEdit ? route('admin.quotes-v2.service-types.store') : null,
            'meta' => ['noun' => ['tipo de servicio', 'tipos de servicio']],
            'editUrl' => $canEdit ? route('admin.quotes-v2.service-types.update', ['serviceType' => 0]) : null,
            'toggleUrl' => $canEdit ? route('admin.quotes-v2.service-types.toggle', ['serviceType' => 0]) : null,
            'deleteUrl' => $canEdit ? route('admin.quotes-v2.service-types.destroy', ['serviceType' => 0]) : null,
            'createFields' => $canEdit ? [
                ['key' => 'code', 'label' => 'Clave', 'required' => true, 'maxlength' => 20, 'placeholder' => 'SRV-MANT', 'pattern' => '^[A-Z0-9-]+$', 'upper' => true],
                ['key' => 'name', 'label' => 'Nombre', 'required' => true, 'maxlength' => 100],
            ] : null,
            'editFields' => $canEdit ? [
                ['key' => 'code', 'label' => 'Clave', 'required' => true, 'maxlength' => 20, 'pattern' => '^[A-Z0-9-]+$', 'upper' => true],
                ['key' => 'name', 'label' => 'Nombre', 'required' => true, 'maxlength' => 100],
            ] : null,
        ]);
    }

    /**
     * Técnicos: usuarios con rol de técnico (mismo criterio que TechnicalServiceService::getTechnicians), con su
     * situación en la fecha ?date=Y-m-d (hoy si no viene). ?quote_id= excluye los servicios generados desde esa
     * misma cotización (no ocupan al técnico contra sí misma). Situación, en este orden:
     *  - Inactivo: users.status distinto de active (no se puede elegir).
     *  - Vacaciones: no hay tabla de ausencias/vacaciones en el sistema; este estado no se produce hoy.
     *  - Ocupado: tiene un servicio (service_technicians + services.service_date) no cancelado en esa fecha.
     *  - Disponible: lo demás.
     * Zona: users no tiene columna de zona ni ciudad; si alguna vez existe (zone/zona/city/ciudad) se usa, si no «—».
     * Serv. semana: servicios no cancelados del técnico con service_date en la semana (lun–dom) de la fecha.
     */
    private function technicians(Request $request): array
    {
        try {
            $date = $request->filled('date') ? \Carbon\Carbon::createFromFormat('Y-m-d', (string) $request->input('date'))->startOfDay() : now()->startOfDay();
        } catch (\Throwable $e) {
            $date = now()->startOfDay();
        }
        $quoteId = $request->filled('quote_id') ? (int) $request->input('quote_id') : null;

        $techs = User::whereHas('role', fn ($q) => $q->where('name_role', 'like', '%cnico%'))
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")->orderBy('first_name')->get();
        $ids = $techs->pluck('id');

        $week = collect();
        $busy = collect();
        if ($ids->isNotEmpty() && Schema::hasTable('service_technicians') && Schema::hasTable('services') && Schema::hasColumn('services', 'service_date')) {
            $base = fn () => DB::table('service_technicians')->join('services', 'services.id', '=', 'service_technicians.service_id')
                ->whereIn('service_technicians.user_id', $ids)
                ->where(fn ($w) => $w->whereNull('services.status')->orWhere('services.status', '<>', 'cancelled'))
                ->when($quoteId && Schema::hasColumn('services', 'from_quote_id'), fn ($w) => $w->where(fn ($x) => $x->whereNull('services.from_quote_id')->orWhere('services.from_quote_id', '<>', $quoteId)));
            $week = $base()->whereBetween('services.service_date', [$date->copy()->startOfWeek()->toDateString(), $date->copy()->endOfWeek()->toDateString()])
                ->selectRaw('service_technicians.user_id, COUNT(*) c')->groupBy('service_technicians.user_id')->pluck('c', 'user_id');
            $busy = $base()->whereDate('services.service_date', $date->toDateString())
                ->selectRaw('service_technicians.user_id, COUNT(*) c')->groupBy('service_technicians.user_id')->pluck('c', 'user_id');
        }

        $zoneCol = collect(['zone', 'zona', 'city', 'ciudad'])->first(fn ($c) => Schema::hasColumn('users', $c));

        return [
            'columns' => [
                ['key' => 'code', 'label' => 'Clave', 'mono' => true, 'width' => '80px'],
                ['key' => 'name', 'label' => 'Técnico'],
                ['key' => 'position', 'label' => 'Especialidad'],
                ['key' => 'zone', 'label' => 'Zona', 'width' => '110px'],
                ['key' => 'week', 'label' => 'Serv. semana', 'type' => 'number', 'width' => '100px'],
                ['key' => 'status', 'label' => 'Situación', 'width' => '110px'],
            ],
            'rows' => $techs->map(function ($u) use ($week, $busy, $zoneCol) {
                $status = $u->status !== 'active' ? 'Inactivo' : (((int) ($busy[$u->id] ?? 0)) > 0 ? 'Ocupado' : 'Disponible');
                $zone = $zoneCol ? trim((string) ($u->{$zoneCol} ?? '')) : '';

                return [
                    'id' => $u->id, 'label' => QuoteV2Presenter::userName($u), 'code' => sprintf('U-%04d', $u->id),
                    'name' => QuoteV2Presenter::userName($u), 'position' => $u->position, 'zone' => $zone !== '' ? $zone : '—',
                    'week' => (int) ($week[$u->id] ?? 0), 'status' => $status, 'available' => $status === 'Disponible',
                    'inactive' => $status === 'Inactivo',
                ];
            })->values(),
            'meta' => ['date' => $date->toDateString(), 'noun' => ['técnico', 'técnicos']],
        ];
    }

    /**
     * Almacenes con Crear / Editar / Activar-Desactivar desde la lupa (18 dic 2026), con las mismas rutas
     * que Inventario › Almacenes (y su permiso). Los inactivos se ven en gris y no se pueden elegir.
     */
    private function warehouses(Request $request): array
    {
        $rows = Schema::hasTable('warehouses')
            ? DB::table('warehouses')->orderByDesc('is_active')->orderBy('id')->get()->map(fn ($w) => self::warehouseRow($w))->values()->all()
            : [];
        $user = $request->user();
        $canCreate = $user && $user->hasPermission('inventory', 'create');
        $canEdit = $user && $user->hasPermission('inventory', 'edit');
        $args = ['id' => 0];
        $fields = [
            ['key' => 'code', 'label' => 'Clave', 'readonly' => true],
            ['key' => 'name', 'label' => 'Almacén', 'required' => true, 'maxlength' => 100],
            ['key' => 'location', 'label' => 'Ubicación', 'maxlength' => 255],
        ];

        return array_filter([
            'columns' => [
                ['key' => 'code', 'label' => 'Clave', 'mono' => true, 'width' => '80px'],
                ['key' => 'name', 'label' => 'Almacén'],
                ['key' => 'location', 'label' => 'Ubicación'],
                ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '92px'],
            ],
            'rows' => $rows,
            'meta' => ['noun' => ['almacén', 'almacenes']],
            'createUrl' => $canCreate ? route('admin.inventory.warehouses.store') : null,
            'allowCreate' => $canCreate ?: null,
            'createFields' => $canCreate ? $fields : null,
            'editUrl' => $canEdit ? route('admin.inventory.warehouses.update', $args) : null,
            'editFields' => $canEdit ? $fields : null,
            'toggleUrl' => $canEdit ? route('admin.inventory.warehouses.toggle', $args) : null,
        ], fn ($v) => $v !== null);
    }

    /** Fila de la lupa de Almacén (también la devuelven alta, edición y activar de Inventario). */
    public static function warehouseRow($w): array
    {
        $code = QuoteV2Presenter::warehouseCode($w);

        return array_filter([
            'id' => (int) $w->id, 'label' => $code . ' · ' . $w->name, 'code' => $code, 'name' => $w->name, 'location' => $w->location ?? '',
            'status' => $w->is_active ? 'Activo' : 'Inactivo', 'inactive' => $w->is_active ? null : true,
        ], fn ($v) => $v !== null);
    }

    /**
     * Material (lupa por celda de la partida): productos activos y servicios (páginas de servicio). Precio sin IVA
     * convertido a la moneda del documento, con la misma regla que QuoteController::searchProducts.
     * ?q= &currency= &exchange_rate=
     */
    private function materials(Request $request): array
    {
        $q = trim((string) $request->input('q', ''));
        $currency = $request->input('currency', 'MXN') === 'USD' ? 'USD' : 'MXN';
        $fx = $request->filled('exchange_rate') ? max(0.01, (float) $request->input('exchange_rate')) : (float) Products::exchangeRate();
        $iva = (float) Products::ivaRate();
        $user = $request->user();
        $costs = $user && $user->hasPermission('products-costs', 'view');

        $hasSupplierSku = Schema::hasColumn('products', 'supplier_sku');
        $hasSp = Schema::hasTable('suppliers_products') && Schema::hasColumn('suppliers_products', 'sku');

        $products = Products::with(['category:id,name'])
            ->where('is_active', 1)
            ->when($q !== '', function ($w) use ($q, $hasSupplierSku, $hasSp) {
                $like = '%' . addcslashes($q, '\%_') . '%';
                $w->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('sku', 'like', $like)
                    ->when($hasSupplierSku, fn ($y) => $y->orWhere('products.supplier_sku', 'like', $like))
                    ->when($hasSp, fn ($y) => $y->orWhereExists(fn ($e) => $e->from('suppliers_products')->whereColumn('suppliers_products.product_id', 'products.id')
                        ->where('suppliers_products.is_primary', true)->where('suppliers_products.sku', 'like', $like)))
                    ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', $like))
                    ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $like)));
            })
            ->when(\App\Services\ServiceMigration\ServiceIdService::newMode(), fn ($query) => \App\Support\ServiceProductDetector::scopeExcludeServiceProducts($query, 'products.name', 'products.category_id'))
            ->orderBy('sku')->limit(300)
            ->get(['id', 'name', 'sku', 'price', 'price_includes_tax', 'stock', 'stock_unit', 'category_id', 'currency', 'lead_time_text', 'cost']);

        $supplierSkus = QuoteV2Presenter::supplierSkus($products->pluck('id'));
        $rows = $products->map(function ($p) use ($currency, $fx, $iva, $costs, $supplierSkus) {
            $native = $p->price_includes_tax ? round((float) $p->price / (1 + $iva / 100), 2) : round((float) $p->price, 2);
            $price = $currency === ($p->currency ?: 'MXN') ? $native : ($currency === 'MXN' ? round($native * $fx, 2) : round($native / $fx, 2));

            return [
                'id' => 'p' . $p->id, 'label' => $p->name, 'kind' => 'producto', 'product_id' => $p->id, 'service_page_id' => null,
                'sku' => $p->sku, 'supplier_sku' => $supplierSkus[$p->id] ?? '—', 'name' => $p->name, 'type' => 'Producto', 'unit' => $p->stock_unit ?: 'pieza',
                'price' => $price, 'price_fmt' => number_format($price, 2), 'stock' => (int) $p->stock,
                'category' => $p->category?->name, 'lead_time' => $p->lead_time_text,
                'cost' => $costs ? (float) $p->cost : null,
            ];
        });

        $services = ServicePage::where('is_active', 1)->where('page_type', ServicePage::TYPE_SERVICE)
            ->when($q !== '', fn ($w) => $w->where('name', 'like', '%' . addcslashes($q, '\%_') . '%'))
            ->orderBy('name')->limit(100)->get(['id', 'name', 'price'])
            ->map(function ($s) use ($currency, $fx) {
                $price = (float) ($s->price ?? 0);
                $price = $currency === 'USD' ? round($price / $fx, 2) : round($price, 2);

                return [
                    'id' => 's' . $s->id, 'label' => $s->name, 'kind' => 'servicio', 'product_id' => null, 'service_page_id' => $s->id,
                    'sku' => '—', 'supplier_sku' => '—', 'name' => $s->name, 'type' => 'Servicio', 'unit' => 'servicio',
                    'price' => $price, 'price_fmt' => number_format($price, 2), 'stock' => null, 'category' => 'Servicios', 'lead_time' => null, 'cost' => null,
                ];
            });

        return [
            'columns' => [
                ['key' => 'sku', 'label' => 'SKU', 'mono' => true, 'width' => '120px'],
                ['key' => 'supplier_sku', 'label' => 'SKU Prov.', 'mono' => true, 'width' => '120px'],
                ['key' => 'name', 'label' => 'Descripción'],
                ['key' => 'type', 'label' => 'Tipo', 'width' => '90px'],
                ['key' => 'unit', 'label' => 'Unidad', 'width' => '80px'],
                ['key' => 'price_fmt', 'label' => 'Precio', 'type' => 'number', 'width' => '110px'],
                ['key' => 'stock', 'label' => 'Existencia', 'type' => 'number', 'width' => '90px'],
            ],
            'rows' => $rows->concat($services)->values(),
            'serverSearch' => true,
            'meta' => ['width' => '960px', 'currency' => $currency, 'noun' => ['material', 'materiales'], 'placeholder' => 'Buscar por SKU, SKU del proveedor, nombre, marca o categoría…'],
        ];
    }

    private function servicePages(): array
    {
        $rows = ServicePage::where('is_active', 1)->where('page_type', ServicePage::TYPE_SERVICE)->orderBy('name')->get(['id', 'name', 'slug'])
            ->map(fn ($s) => ['id' => $s->id, 'label' => $s->name, 'name' => $s->name, 'slug' => $s->slug])->values();

        return [
            'columns' => [['key' => 'name', 'label' => 'Servicio'], ['key' => 'slug', 'label' => 'Página', 'mono' => true]],
            'rows' => $rows,
        ];
    }

    /** «Crear cliente» desde la ayuda: mismas reglas que el alta clásica (ClientManageController::store). */
    public function store(Request $request, string $entity): JsonResponse
    {
        abort_unless($entity === 'customers', 405, 'Esta lista no permite altas desde la ayuda.');
        abort_unless($request->user()?->hasPermission('clients', 'create'), 403);

        $maxId = (int) Customer::max('id');
        $sub = Request::create('/', 'POST', array_merge(
            $request->only(['full_name', 'company', 'email', 'phone', 'rfc', 'tipo_persona', 'city', 'state', 'postal_code']),
            ['source' => 'admin', 'status' => 'active', 'sin_correo' => $request->filled('email') ? 0 : 1, 'document_type' => '']
        ));
        $sub->setUserResolver(fn () => $request->user());
        $sub->setLaravelSession($request->session());
        app()->instance('request', $sub);
        try {
            app(ClientManageController::class)->store($sub);
        } finally {
            app()->instance('request', $request);
        }

        $customer = Customer::where('id', '>', $maxId)->orderByDesc('id')->firstOrFail();
        if ($request->filled('city') || $request->filled('postal_code') || $request->filled('state')) {
            if (! $customer->customer_addresses()->exists()) {
                $customer->customer_addresses()->create([
                    'label' => 'fiscal', 'recipient_name' => trim($customer->first_name . ' ' . $customer->last_name),
                    'phone' => $customer->phone, 'address_line1' => '', 'city' => $request->input('city'),
                    'state' => $request->input('state'), 'postal_code' => $request->input('postal_code'),
                    'country' => 'México', 'is_default' => true,
                ]);
            }
        }

        return response()->json(['row' => array_merge(DocumentController::customerChip($customer), ['status' => 'Activo'])], 201);
    }
}
