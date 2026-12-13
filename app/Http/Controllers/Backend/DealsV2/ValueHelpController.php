<?php

namespace App\Http\Controllers\Backend\DealsV2;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\User;
use App\Services\DealCustomerRegistrar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Ayuda de valores F4 («lupa») de Negocios v2. Misma forma que ProductsV2\ValueHelpController para que
 * sap-f4.js funcione sin cambios:
 *
 * GET  admin.deals-v2.f4 {entity}       → {columns, rows, createFields?, meta}
 * POST admin.deals-v2.f4.store {entity} → alta rápida (solo «customers»), devuelve {row, message}
 *
 * customers busca en el servidor (?q=, sin acentos por la intercalación de MySQL, por nombre, empresa, correo,
 * teléfono o RFC) y pagina de 50 en 50 (?page=); meta.total trae cuántos hay. El alta de cliente reutiliza
 * DealCustomerRegistrar::fromContact(), que no duplica: si el correo o el teléfono ya son de un cliente, lo liga
 * (row.linked = true y el mensaje «Se ligó al cliente existente …»).
 */
class ValueHelpController extends Controller
{
    public const PER_PAGE = 50;

    private const ENTITIES = ['pipelines', 'stages', 'owners', 'customers', 'contacts', 'currencies', 'lost-reasons', 'tags', 'statuses'];

    /** Diálogo: título, sustantivo [singular, plural], placeholder, ancho. */
    private const META = [
        'pipelines' => ['Seleccionar pipeline', ['pipeline', 'pipelines'], 'Buscar pipeline…', '620px'],
        'stages' => ['Seleccionar etapa', ['etapa', 'etapas'], 'Buscar etapa…', '620px'],
        'owners' => ['Seleccionar responsable', ['usuario', 'usuarios'], 'Buscar por nombre o correo…', '680px'],
        'customers' => ['Seleccionar cliente', ['cliente', 'clientes'], 'Buscar por nombre, empresa, correo, teléfono o RFC…', '900px'],
        'contacts' => ['Seleccionar contacto', ['contacto', 'contactos'], 'Buscar contacto…', '760px'],
        'currencies' => ['Seleccionar moneda', ['moneda', 'monedas'], 'Buscar por código o moneda…', '640px'],
        'lost-reasons' => ['Seleccionar motivo de pérdida', ['motivo', 'motivos'], 'Buscar motivo…', '520px'],
        'tags' => ['Seleccionar etiquetas', ['etiqueta', 'etiquetas'], 'Buscar etiqueta…', null],
        'statuses' => ['Seleccionar estado', ['estado', 'estados'], 'Buscar…', '520px'],
    ];

    public function index(Request $request, string $entity): JsonResponse
    {
        abort_unless(in_array($entity, self::ENTITIES, true), 404);

        $data = match ($entity) {
            'pipelines' => $this->pipelines(),
            'stages' => $this->stages((int) $request->query('pipeline_id')),
            'owners' => $this->owners(),
            'customers' => $this->customers($request),
            'contacts' => $this->contacts((int) $request->query('customer_id')),
            'currencies' => $this->currencies(),
            'lost-reasons' => $this->lostReasons(),
            'tags' => $this->tags(),
            'statuses' => $this->statuses(),
        };
        [$title, $noun, $ph, $width] = self::META[$entity];
        $data['meta'] = array_filter(array_merge(['title' => $title, 'noun' => $noun, 'placeholder' => $ph, 'width' => $width], $data['meta'] ?? []), fn ($v) => $v !== null);

        return response()->json($data);
    }

    public function store(Request $request, string $entity): JsonResponse
    {
        abort_unless(in_array($entity, self::ENTITIES, true), 404);
        abort_unless($entity === 'customers', 405, 'Esta lista no permite altas desde la ayuda.');
        $user = $request->user();
        abort_unless($user && ($user->hasPermission('deals', 'create') || $user->hasPermission('deals', 'edit')), 403);

        return $this->createCustomer($request);
    }

    // ---------------------------------------------------------------- listas

    public static function stageLabel(PipelineStage $s): string
    {
        return $s->name . ' · ' . (int) $s->probability . ' %';
    }

    public static function stageKind(PipelineStage $s): string
    {
        return $s->is_won ? 'won' : ($s->is_lost ? 'lost' : 'open');
    }

    private function pipelines(): array
    {
        $rows = Pipeline::query()->deals()->withCount('stages')->orderByDesc('is_default')->orderBy('name')->get()->map(fn ($p) => [
            'id' => $p->id,
            'label' => $p->name,
            'name' => $p->name,
            'stages' => (int) $p->stages_count,
            'default' => $p->is_default ? 'Sí' : '',
            'status' => $p->is_active ? 'Activo' : 'Inactivo',
            'inactive' => ! $p->is_active,
        ])->values();

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Pipeline'],
                ['key' => 'stages', 'label' => 'Etapas', 'type' => 'number', 'width' => '76px'],
                ['key' => 'default', 'label' => 'Predeterminado', 'width' => '120px'],
                ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '92px'],
            ],
            'rows' => $rows,
        ];
    }

    private function stages(int $pipelineId): array
    {
        $kinds = ['open' => 'Abierta', 'won' => 'Ganado', 'lost' => 'Perdido'];
        $rows = $pipelineId ? PipelineStage::where('pipeline_id', $pipelineId)->orderBy('order')->get()->map(fn ($s) => [
            'id' => $s->id,
            'label' => self::stageLabel($s),
            'name' => $s->name,
            'probability' => (int) $s->probability . ' %',
            'prob' => (int) $s->probability,
            'kind' => self::stageKind($s),
            'type' => $kinds[self::stageKind($s)],
        ])->values() : collect();

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Etapa'],
                ['key' => 'probability', 'label' => 'Probabilidad', 'type' => 'number', 'width' => '110px'],
                ['key' => 'type', 'label' => 'Tipo', 'width' => '100px'],
            ],
            'rows' => $rows,
        ];
    }

    private function owners(): array
    {
        $rows = User::query()->with('role')->orderBy('first_name')->orderBy('last_name')->get()->map(fn ($u) => [
            'id' => $u->id,
            'label' => trim($u->first_name . ' ' . $u->last_name),
            'name' => trim($u->first_name . ' ' . $u->last_name),
            'email' => $u->email,
            'role' => optional($u->role)->name_role_es ?: optional($u->role)->name_role,
            'status' => ($u->status ?? 'active') === 'active' ? 'Activo' : 'Inactivo',
            'inactive' => ($u->status ?? 'active') !== 'active',
        ])->values();

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Responsable'],
                ['key' => 'email', 'label' => 'Correo', 'width' => '220px'],
                ['key' => 'role', 'label' => 'Rol', 'width' => '130px'],
                ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '86px'],
            ],
            'rows' => $rows,
        ];
    }

    public static function customerRow(Customer $c): array
    {
        $name = trim($c->first_name . ' ' . $c->last_name);

        return [
            'id' => $c->id,
            'label' => trim((string) ($c->company ?: $name)),
            'name' => $name,
            'company' => $c->company,
            'email' => $c->email,
            'phone' => $c->phone,
            'rfc' => $c->rfc,
            'status' => $c->status === 'active' ? 'Activo' : 'Inactivo',
            'inactive' => $c->status !== 'active',
        ];
    }

    private function customers(Request $request): array
    {
        $q = trim((string) $request->query('q', ''));
        $page = max(1, (int) $request->query('page', 1));
        $query = Customer::query();
        foreach (array_filter(preg_split('/\s+/u', $q) ?: []) as $token) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $token) . '%';
            $digits = preg_replace('/\D+/', '', $token);
            $query->where(function ($w) use ($like, $digits) {
                $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                    ->orWhere('company', 'like', $like)->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)->orWhere('rfc', 'like', $like);
                if (strlen($digits) >= 3) {
                    $w->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone,' ',''),'-',''),'(',''),')','') LIKE ?", ['%' . $digits . '%']);
                }
            });
        }
        $total = (clone $query)->count();
        $rows = $query->orderByRaw("COALESCE(NULLIF(company, ''), first_name)")->orderBy('id')
            ->forPage($page, self::PER_PAGE)->get()->map(fn ($c) => self::customerRow($c))->values();

        return [
            'columns' => [
                ['key' => 'label', 'label' => 'Cliente', 'width' => '220px'],
                ['key' => 'name', 'label' => 'Contacto', 'width' => '170px'],
                ['key' => 'email', 'label' => 'Correo'],
                ['key' => 'phone', 'label' => 'Teléfono', 'width' => '116px'],
                ['key' => 'rfc', 'label' => 'RFC', 'mono' => true, 'width' => '120px'],
            ],
            'rows' => $rows,
            'createFields' => [
                ['key' => 'name', 'label' => 'Nombre', 'required' => true, 'maxlength' => 180],
                ['key' => 'company', 'label' => 'Empresa', 'maxlength' => 255],
                ['key' => 'email', 'label' => 'Correo', 'maxlength' => 255],
                ['key' => 'phone', 'label' => 'Teléfono', 'maxlength' => 30],
            ],
            'meta' => ['total' => $total, 'page' => $page, 'per_page' => self::PER_PAGE, 'server_search' => true, 'q' => $q !== '' ? $q : null],
        ];
    }

    public static function contactRow(CustomerContact $c): array
    {
        return [
            'id' => $c->id,
            'label' => $c->name,
            'name' => $c->name,
            'position' => $c->position,
            'email' => $c->email,
            'phone' => $c->phone,
            'primary' => $c->is_primary ? 'Principal' : '',
        ];
    }

    private function contacts(int $customerId): array
    {
        $rows = $customerId ? CustomerContact::where('customer_id', $customerId)
            ->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn ($c) => self::contactRow($c))->values() : collect();

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Contacto'],
                ['key' => 'position', 'label' => 'Cargo', 'width' => '160px'],
                ['key' => 'email', 'label' => 'Correo', 'width' => '200px'],
                ['key' => 'phone', 'label' => 'Teléfono', 'width' => '116px'],
                ['key' => 'primary', 'label' => '', 'width' => '84px'],
            ],
            'rows' => $rows,
        ];
    }

    private function currencies(): array
    {
        $rate = (float) Setting::get('ecommerce.usd_to_mxn_rate', 17.5);

        return [
            'columns' => [
                ['key' => 'code', 'label' => 'Código', 'mono' => true, 'width' => '84px'],
                ['key' => 'name', 'label' => 'Moneda'],
                ['key' => 'rate', 'label' => 'Tipo de cambio', 'type' => 'number', 'width' => '150px'],
            ],
            'rows' => [
                ['id' => 'MXN', 'label' => 'MXN', 'code' => 'MXN', 'name' => 'Peso mexicano', 'rate' => '1.00 (base)'],
                ['id' => 'USD', 'label' => 'USD', 'code' => 'USD', 'name' => 'Dólar estadounidense', 'rate' => number_format($rate, 2)],
            ],
            'meta' => ['default' => ['id' => 'MXN', 'label' => 'Usar predeterminada (MXN)']],
        ];
    }

    private function lostReasons(): array
    {
        $rows = collect(config('deals.lost_reasons', []))->map(fn ($r) => ['id' => $r, 'label' => $r, 'name' => $r])->values();

        return ['columns' => [['key' => 'name', 'label' => 'Motivo de pérdida']], 'rows' => $rows];
    }

    private function statuses(): array
    {
        return [
            'columns' => [['key' => 'name', 'label' => 'Estado', 'dot' => true]],
            'rows' => [
                ['id' => 'open', 'label' => 'Abierto', 'name' => 'Abierto'],
                ['id' => 'won', 'label' => 'Ganado', 'name' => 'Ganado'],
                ['id' => 'lost', 'label' => 'Perdido', 'name' => 'Perdido'],
            ],
        ];
    }

    private function tags(): array
    {
        $counts = DB::table('deal_tag')->selectRaw('tag_id, COUNT(*) c')->groupBy('tag_id')->pluck('c', 'tag_id');
        $rows = Tag::query()->orderBy('name')->get(['id', 'name'])->map(fn ($t) => [
            'id' => $t->id, 'label' => $t->name, 'name' => $t->name, 'deals' => (int) ($counts[$t->id] ?? 0),
        ])->values();

        return [
            'columns' => [['key' => 'name', 'label' => 'Etiqueta'], ['key' => 'deals', 'label' => 'Negocios', 'type' => 'number', 'width' => '96px']],
            'rows' => $rows,
        ];
    }

    // ---------------------------------------------------------------- alta rápida de cliente

    private function createCustomer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'company' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
        ], [
            'name.required' => 'Escribe el nombre del cliente.',
            'email.email' => 'El correo no es válido.',
        ]);

        $result = app(DealCustomerRegistrar::class)->fromContact([
            'contact_snapshot_name' => $data['name'],
            'company_snapshot' => $data['company'] ?? '',
            'contact_snapshot_email' => $data['email'] ?? null,
            'contact_snapshot_phone' => $data['phone'] ?? '',
        ]);
        /** @var Customer $customer */
        $customer = $result['customer'];
        $row = self::customerRow($customer) + ['linked' => ! $result['created']];
        $name = trim($customer->first_name . ' ' . $customer->last_name);
        $message = $result['created']
            ? 'Se creó el cliente «' . ($row['label'] ?: $name) . '».'
            : 'Se ligó al cliente existente «' . ($row['label'] ?: $name) . '» (mismo correo o teléfono): no se duplicó.';

        return response()->json(['row' => $row, 'message' => $message], $result['created'] ? 201 : 200);
    }
}
