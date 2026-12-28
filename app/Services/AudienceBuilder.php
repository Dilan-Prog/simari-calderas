<?php

namespace App\Services;

use App\Models\Audience;
use App\Models\AudienceMember;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Tag;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * Audiencias: arma las consultas de leads y clientes a partir de las reglas de una audiencia
 * y devuelve sus miembros en una fila unificada:
 *   {type, id, name, company, email, phone (E.164), tags, url, customer_id, first_name, last_name, country, zip}
 *
 * Definición (spec): ['entity' => leads|customers|both, 'match' => all|any, 'rules' => [{field, op, value}]]
 *
 * - Las reglas "Comunes" aplican a leads y a clientes; las de "Leads" solo a leads y las de "Clientes"
 *   solo a clientes. En una audiencia "Ambos", una regla que no aplica a un tipo se ignora para ese tipo.
 * - "Ambos" une leads y clientes sin repetir personas: primero los clientes y luego los leads que no
 *   coinciden con ninguno (por cliente ligado, correo o teléfono E.164).
 */
class AudienceBuilder
{
    /** Pedidos de la tienda que cuentan como compra (pagados en adelante). */
    public const PAID_ORDER_STATUSES = ['pagado', 'en_preparacion', 'enviado', 'entregado'];

    public const CUSTOMER_SOURCES = [
        'web'      => 'Sitio web',
        'whatsapp' => 'WhatsApp',
        'admin'    => 'Administración',
        'correo'   => 'Correo',
        'campaña'  => 'Campaña',
        'referido' => 'Referido',
    ];

    public const CUSTOMER_STATUSES = [
        'active'    => 'Activo',
        'inactive'  => 'Inactivo',
        'suspended' => 'Suspendido',
    ];

    public const COUNT_CACHE_SECONDS = 300;

    private const OPS = [
        'any'         => 'tiene alguna de',
        'all'         => 'tiene todas',
        'none'        => 'no tiene ninguna de',
        'in'          => 'es alguno de',
        'not_in'      => 'no es ninguno de',
        'contains'    => 'contiene',
        'not_contains'=> 'no contiene',
        'yes'         => 'sí',
        'no'          => 'no',
        'between'     => 'entre fechas',
        'within'      => 'en los últimos N días',
        'older'       => 'hace más de N días',
        'gte'         => 'al menos',
        'lte'         => 'como máximo',
        'is'          => 'es',
        'unassigned'  => 'sin responsable',
    ];

    /**
     * Catálogo de campos. input por operador: multi | text | number | daterange | select | none.
     * group: common (leads y clientes) | leads | customers.
     */
    public static function fields(): array
    {
        $yesNo = ['yes' => 'none', 'no' => 'none'];

        return [
            // ── Comunes ──
            'tags'            => ['label' => 'Etiquetas', 'group' => 'common', 'ops' => ['any' => 'multi', 'all' => 'multi', 'none' => 'multi'], 'options' => 'tags'],
            'created_at'      => ['label' => 'Fecha de alta', 'group' => 'common', 'ops' => ['between' => 'daterange', 'within' => 'number', 'older' => 'number']],
            'has_email'       => ['label' => 'Tiene correo', 'group' => 'common', 'ops' => $yesNo],
            'has_phone'       => ['label' => 'Tiene teléfono', 'group' => 'common', 'ops' => $yesNo],
            'company'         => ['label' => 'Empresa', 'group' => 'common', 'ops' => ['contains' => 'text', 'not_contains' => 'text']],

            // ── Leads ──
            'lead.source'        => ['label' => 'Origen del lead', 'group' => 'leads', 'ops' => ['in' => 'multi', 'not_in' => 'multi'], 'options' => 'lead_sources'],
            'lead.stage'         => ['label' => 'Etapa del embudo', 'group' => 'leads', 'ops' => ['in' => 'multi', 'not_in' => 'multi'], 'options' => 'stages'],
            'lead.assigned_to'   => ['label' => 'Responsable', 'group' => 'leads', 'ops' => ['in' => 'multi', 'unassigned' => 'none'], 'options' => 'users'],
            'lead.state'         => ['label' => 'Abierto / cerrado', 'group' => 'leads', 'ops' => ['is' => 'select'], 'options' => 'lead_states'],
            'lead.status'        => ['label' => 'Estado del lead', 'group' => 'leads', 'ops' => ['in' => 'multi', 'not_in' => 'multi'], 'options' => 'lead_statuses'],
            'lead.last_activity' => ['label' => 'Última actividad', 'group' => 'leads', 'ops' => ['within' => 'number', 'older' => 'number']],
            'lead.has_whatsapp'  => ['label' => 'Tiene WhatsApp', 'group' => 'leads', 'ops' => $yesNo],
            'lead.utm_campaign'  => ['label' => 'Campaña (UTM campaign)', 'group' => 'leads', 'ops' => ['contains' => 'text', 'not_contains' => 'text']],
            'lead.utm_source'    => ['label' => 'Fuente (UTM source)', 'group' => 'leads', 'ops' => ['contains' => 'text', 'not_contains' => 'text']],
            'lead.converted'     => ['label' => 'Convertido a cliente', 'group' => 'leads', 'ops' => $yesNo],

            // ── Clientes ──
            'customer.channel'         => ['label' => 'Llegó por', 'group' => 'customers', 'ops' => ['in' => 'multi', 'not_in' => 'multi'], 'options' => 'customer_channels'],
            'customer.source'          => ['label' => 'Medio de captura (anterior)', 'group' => 'customers', 'ops' => ['in' => 'multi', 'not_in' => 'multi'], 'options' => 'customer_sources'],
            'customer.status'          => ['label' => 'Estatus del cliente', 'group' => 'customers', 'ops' => ['in' => 'multi'], 'options' => 'customer_statuses'],
            'customer.city'            => ['label' => 'Ciudad (dirección)', 'group' => 'customers', 'ops' => ['contains' => 'text']],
            'customer.state'           => ['label' => 'Estado (dirección)', 'group' => 'customers', 'ops' => ['contains' => 'text']],
            'customer.quotes_count'    => ['label' => 'Número de cotizaciones', 'group' => 'customers', 'ops' => ['gte' => 'number', 'lte' => 'number']],
            'customer.quoted_within'   => ['label' => 'Cotizado en los últimos N días', 'group' => 'customers', 'ops' => ['yes' => 'number', 'no' => 'number']],
            'customer.purchases_total' => ['label' => 'Compras en tienda (total $)', 'group' => 'customers', 'ops' => ['gte' => 'number', 'lte' => 'number']],
        ];
    }

    /** Catálogo para el constructor de reglas (JSON): campos con operadores y opciones resueltas. */
    public function catalog(): array
    {
        $options = $this->options();
        $groups = ['common' => 'Comunes', 'leads' => 'Leads', 'customers' => 'Clientes'];
        $out = [];
        foreach (self::fields() as $key => $f) {
            $ops = [];
            foreach ($f['ops'] as $op => $input) {
                $label = self::OPS[$op];
                if ($key === 'customer.quoted_within') {
                    $label = $op === 'yes' ? 'sí, en los últimos N días' : 'no, en los últimos N días';
                }
                $ops[] = ['key' => $op, 'label' => $label, 'input' => $input];
            }
            $out[] = [
                'key'        => $key,
                'label'      => $f['label'],
                'group'      => $f['group'],
                'groupLabel' => $groups[$f['group']],
                'ops'        => $ops,
                'options'    => isset($f['options']) ? ($options[$f['options']] ?? []) : [],
            ];
        }

        return $out;
    }

    /** Opciones de los selects (etiquetas, etapas, responsables, orígenes...). */
    public function options(): array
    {
        $list = fn (array $map) => collect($map)->map(fn ($l, $v) => ['value' => (string) $v, 'label' => $l])->values()->all();

        $funnels = Pipeline::query()->where('channel', Pipeline::CHANNEL_WHATSAPP)->pluck('name', 'id');
        $stages = PipelineStage::query()
            ->whereIn('pipeline_id', $funnels->keys())
            ->orderBy('pipeline_id')->orderBy('order')
            ->get(['id', 'pipeline_id', 'name'])
            ->map(fn ($s) => ['value' => (string) $s->id, 'label' => $s->name . ($funnels->count() > 1 ? ' · ' . $funnels[$s->pipeline_id] : '')])
            ->all();

        return [
            'tags'              => Tag::query()->orderBy('name')->get(['id', 'name', 'color'])->map(fn ($t) => ['value' => (string) $t->id, 'label' => $t->name, 'color' => $t->color])->all(),
            'stages'            => $stages,
            'users'             => User::query()->where('status', 'active')->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
                ->map(fn ($u) => ['value' => (string) $u->id, 'label' => trim($u->first_name . ' ' . $u->last_name)])->all(),
            'lead_sources'      => $list(Lead::SOURCES),
            'lead_statuses'     => $list(Lead::STATUSES),
            'lead_states'       => $list(['open' => 'Abierto', 'closed' => 'Cerrado']),
            'customer_sources'  => $list(\App\Support\ClientCatalogs::sources(self::CUSTOMER_SOURCES)),
            'customer_channels' => $list(\App\Support\TrafficChannel::all()),
            'customer_statuses' => $list(self::CUSTOMER_STATUSES),
        ];
    }

    // ── Definición ──────────────────────────────────────────────────────

    /** Limpia la definición: descarta campos/operadores desconocidos y reglas sin valor (filas a medio llenar). */
    public function normalizeSpec(array $spec): array
    {
        if (($spec['type'] ?? null) === Audience::TYPE_MANUAL) {
            // Personalizada manual: los leads y clientes de audience_members; sin reglas.
            $id = is_numeric($spec['audience_id'] ?? null) ? (int) $spec['audience_id'] : 0;

            $customers = $id > 0 && AudienceMember::supportsCustomers() && DB::table('audience_members')->where('audience_id', $id)->whereNotNull('customer_id')->exists();

            return ['entity' => $customers ? 'both' : 'leads', 'match' => 'all', 'rules' => [], 'type' => Audience::TYPE_MANUAL, 'audience_id' => max(0, $id)];
        }

        $entity = in_array($spec['entity'] ?? null, array_keys(Audience::ENTITIES), true) ? $spec['entity'] : 'leads';
        $match = ($spec['match'] ?? 'all') === 'any' ? 'any' : 'all';
        $fields = self::fields();
        $rules = [];

        foreach ((array) ($spec['rules'] ?? []) as $rule) {
            if (! is_array($rule)) {
                continue;
            }
            $field = (string) ($rule['field'] ?? '');
            $op = (string) ($rule['op'] ?? '');
            if (! isset($fields[$field]['ops'][$op])) {
                continue;
            }
            $value = $this->normalizeValue($fields[$field]['ops'][$op], $rule['value'] ?? null, $field);
            if ($value === false) {
                continue;
            }
            $rules[] = ['field' => $field, 'op' => $op, 'value' => $value];
        }

        return ['entity' => $entity, 'match' => $match, 'rules' => $rules];
    }

    /** Valor limpio según el tipo de entrada, o false si la regla está incompleta. */
    private function normalizeValue(string $input, mixed $value, string $field): mixed
    {
        switch ($input) {
            case 'none':
                return null;
            case 'multi':
                $vals = collect(is_array($value) ? $value : [$value])
                    ->map(fn ($v) => is_scalar($v) ? trim((string) $v) : '')
                    ->filter(fn ($v) => $v !== '')
                    ->unique()->values()->all();

                return $vals ?: false;
            case 'select':
                $v = is_scalar($value) ? trim((string) $value) : '';

                return $v !== '' ? $v : false;
            case 'text':
                $v = is_scalar($value) ? trim((string) $value) : '';

                return $v !== '' ? mb_substr($v, 0, 150) : false;
            case 'number':
                if (! is_numeric($value) || (float) $value < 0) {
                    return false;
                }

                return str_contains($field, 'purchases') ? round((float) $value, 2) : (int) $value;
            case 'daterange':
                $from = $this->date(is_array($value) ? ($value['from'] ?? null) : null);
                $to = $this->date(is_array($value) ? ($value['to'] ?? null) : null);

                return ($from || $to) ? ['from' => $from, 'to' => $to] : false;
        }

        return false;
    }

    private function date(mixed $v): ?string
    {
        if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-m-d', $v)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    /** Spec normalizada de una audiencia personalizada manual. */
    private function isManual(array $spec): bool
    {
        return ($spec['type'] ?? null) === Audience::TYPE_MANUAL;
    }

    private function includes(array $spec, string $type): bool
    {
        return $spec['entity'] === 'both' || $spec['entity'] === $type;
    }

    // ── Consultas ───────────────────────────────────────────────────────

    /** Consulta de leads de la audiencia (null si la audiencia no incluye leads). */
    public function leadQuery(array $spec, string $search = ''): ?Builder
    {
        $spec = $this->normalizeSpec($spec);
        if (! $this->includes($spec, 'leads')) {
            return null;
        }

        $q = Lead::query()->notMerged(); // los leads unificados en otro son el mismo contacto
        if ($this->isManual($spec)) {
            $q->whereIn('leads.id', DB::table('audience_members')->select('lead_id')->where('audience_id', $spec['audience_id']));
        } else {
            $this->applyRules($q, $spec, 'leads');
        }
        if (($s = trim($search)) !== '') {
            $like = '%' . $s . '%';
            $q->where(fn ($w) => $w->where('leads.contact_name', 'like', $like)
                ->orWhere('leads.contact_email', 'like', $like)
                ->orWhere('leads.contact_company', 'like', $like)
                ->orWhere('leads.contact_phone', 'like', $like)
                ->orWhere('leads.phone_normalized', 'like', $like));
        }

        return $q;
    }

    /** Consulta de clientes de la audiencia (null si la audiencia no incluye clientes). */
    public function customerQuery(array $spec, string $search = ''): ?Builder
    {
        $spec = $this->normalizeSpec($spec);
        if (! $this->includes($spec, 'customers')) {
            return null;
        }

        $q = Customer::query();
        if ($this->isManual($spec)) {
            $q->whereIn('customers.id', DB::table('audience_members')->select('customer_id')->where('audience_id', $spec['audience_id'])->whereNotNull('customer_id'));
        } else {
            $this->applyRules($q, $spec, 'customers');
        }
        if (($s = trim($search)) !== '') {
            $like = '%' . $s . '%';
            $q->where(fn ($w) => $w->whereRaw("CONCAT(COALESCE(customers.first_name,''), ' ', COALESCE(customers.last_name,'')) like ?", [$like])
                ->orWhere('customers.email', 'like', $like)
                ->orWhere('customers.company', 'like', $like)
                ->orWhere('customers.phone', 'like', $like));
        }

        return $q;
    }

    private function applyRules(Builder $q, array $spec, string $type): void
    {
        $fields = self::fields();
        $applicable = array_values(array_filter($spec['rules'], fn ($r) => in_array($fields[$r['field']]['group'], ['common', $type], true)));

        if (! $applicable) {
            // "Cualquiera" con reglas que ninguna aplica a este tipo: nadie de este tipo entra.
            if ($spec['match'] === 'any' && $spec['rules']) {
                $q->whereRaw('1 = 0');
            }

            return;
        }

        $q->where(function (Builder $w) use ($applicable, $spec, $type) {
            foreach ($applicable as $rule) {
                $method = $spec['match'] === 'any' ? 'orWhere' : 'where';
                $w->{$method}(fn (Builder $r) => $type === 'leads' ? $this->leadRule($r, $rule) : $this->customerRule($r, $rule));
            }
        });
    }

    private function leadRule(Builder $q, array $rule): void
    {
        ['field' => $field, 'op' => $op, 'value' => $v] = $rule;

        match ($field) {
            'tags'              => $this->tagRule($q, 'lead_tag', 'lead_id', 'leads.id', $op, $v),
            'created_at'        => $this->dateRule($q, 'leads.created_at', $op, $v),
            'has_email'         => $this->filled($q, ['leads.contact_email'], $op === 'yes'),
            'has_phone'         => $this->filled($q, ['leads.phone_normalized', 'leads.contact_phone'], $op === 'yes'),
            'company'           => $this->textRule($q, 'leads.contact_company', $op, $v),
            'lead.source'       => $this->inRule($q, 'leads.source', $op, $v),
            'lead.stage'        => $this->inRule($q, 'leads.pipeline_stage_id', $op, array_map('intval', $v)),
            'lead.assigned_to'  => $op === 'unassigned' ? $q->whereNull('leads.assigned_to') : $q->whereIn('leads.assigned_to', array_map('intval', $v)),
            'lead.state'        => $v === 'closed' ? $q->whereNotIn('leads.status', Lead::OPEN_STATUSES) : $q->whereIn('leads.status', Lead::OPEN_STATUSES),
            'lead.status'       => $this->inRule($q, 'leads.status', $op, $v),
            'lead.last_activity'=> $op === 'within'
                ? $q->whereRaw('COALESCE(leads.last_activity_at, leads.created_at) >= ?', [now()->subDays($v)])
                : $q->whereRaw('COALESCE(leads.last_activity_at, leads.created_at) < ?', [now()->subDays($v)]),
            'lead.has_whatsapp' => $op === 'yes'
                ? $q->where(fn ($w) => $w->whereNotNull('leads.whatsapp_conversation_id')->orWhere('leads.source', 'whatsapp')
                    ->orWhere(fn ($x) => $this->filled($x, ['leads.whatsapp_normalized', 'leads.contact_whatsapp'], true)))
                : $q->whereNull('leads.whatsapp_conversation_id')->where(fn ($w) => $w->where('leads.source', '!=', 'whatsapp')->orWhereNull('leads.source'))
                    ->where(fn ($x) => $this->filled($x, ['leads.whatsapp_normalized', 'leads.contact_whatsapp'], false)),
            'lead.utm_campaign' => $this->textRule($q, 'leads.utm_campaign', $op, $v),
            'lead.utm_source'   => $this->textRule($q, 'leads.utm_source', $op, $v),
            'lead.converted'    => $op === 'yes' ? $q->whereNotNull('leads.customer_id') : $q->whereNull('leads.customer_id'),
            default             => null,
        };
    }

    private function customerRule(Builder $q, array $rule): void
    {
        ['field' => $field, 'op' => $op, 'value' => $v] = $rule;

        match ($field) {
            'tags'            => $this->tagRule($q, 'customer_tag', 'customer_id', 'customers.id', $op, $v),
            'created_at'      => $this->dateRule($q, 'customers.created_at', $op, $v),
            'has_email'       => $this->filled($q, ['customers.email'], $op === 'yes'),
            'has_phone'       => $this->filled($q, ['customers.phone'], $op === 'yes'),
            'company'         => $this->textRule($q, 'customers.company', $op, $v),
            'customer.channel' => $this->inRule($q, 'customers.channel', $op, $v),
            'customer.source' => $this->inRule($q, 'customers.source', $op, $v),
            'customer.status' => $this->inRule($q, 'customers.status', $op, $v),
            'customer.city', 'customer.state' => $q->whereExists(fn ($s) => $s->select(DB::raw(1))->from('customer_addresses')
                ->whereColumn('customer_addresses.customer_id', 'customers.id')
                ->where('customer_addresses.' . ($field === 'customer.city' ? 'city' : 'state'), 'like', '%' . $v . '%')),
            'customer.quotes_count' => $q->whereRaw(
                '(select count(*) from quotes where quotes.customer_id = customers.id) ' . ($op === 'gte' ? '>=' : '<=') . ' ?', [$v]
            ),
            'customer.quoted_within' => $q->{$op === 'yes' ? 'whereExists' : 'whereNotExists'}(fn ($s) => $s->select(DB::raw(1))->from('quotes')
                ->whereColumn('quotes.customer_id', 'customers.id')
                ->where('quotes.created_at', '>=', now()->subDays($v))),
            'customer.purchases_total' => $q->whereRaw(
                '(select coalesce(sum(store_orders.total), 0) from store_orders where store_orders.customer_id = customers.id and store_orders.status in ('
                . implode(',', array_fill(0, count(self::PAID_ORDER_STATUSES), '?')) . ')) ' . ($op === 'gte' ? '>=' : '<=') . ' ?',
                [...self::PAID_ORDER_STATUSES, $v]
            ),
            default => null,
        };
    }

    private function tagRule(Builder $q, string $pivot, string $fk, string $ownerCol, string $op, array $ids): void
    {
        $ids = array_map('intval', $ids);
        $exists = fn (array $tagIds) => fn ($s) => $s->select(DB::raw(1))->from($pivot)
            ->whereColumn("{$pivot}.{$fk}", $ownerCol)
            ->whereIn("{$pivot}.tag_id", $tagIds);

        if ($op === 'any') {
            $q->whereExists($exists($ids));
        } elseif ($op === 'all') {
            foreach ($ids as $id) {
                $q->whereExists($exists([$id]));
            }
        } else {
            $q->whereNotExists($exists($ids));
        }
    }

    private function dateRule(Builder $q, string $col, string $op, mixed $v): void
    {
        if ($op === 'between') {
            if ($v['from']) {
                $q->where($col, '>=', Carbon::parse($v['from'])->startOfDay());
            }
            if ($v['to']) {
                $q->where($col, '<=', Carbon::parse($v['to'])->endOfDay());
            }
        } elseif ($op === 'within') {
            $q->where($col, '>=', now()->subDays($v));
        } else {
            $q->where($col, '<', now()->subDays($v));
        }
    }

    private function inRule(Builder $q, string $col, string $op, array $values): void
    {
        $op === 'not_in'
            ? $q->where(fn ($w) => $w->whereNotIn($col, $values)->orWhereNull($col))
            : $q->whereIn($col, $values);
    }

    private function textRule(Builder $q, string $col, string $op, string $v): void
    {
        $op === 'not_contains'
            ? $q->where(fn ($w) => $w->where($col, 'not like', '%' . $v . '%')->orWhereNull($col))
            : $q->where($col, 'like', '%' . $v . '%');
    }

    /** Alguna de las columnas tiene valor ($filled) o ninguna lo tiene (!$filled). */
    private function filled(Builder $q, array $cols, bool $filled): void
    {
        if ($filled) {
            $q->where(function ($w) use ($cols) {
                foreach ($cols as $c) {
                    $w->orWhere(fn ($x) => $x->whereNotNull($c)->where($c, '!=', ''));
                }
            });
        } else {
            foreach ($cols as $c) {
                $q->where(fn ($x) => $x->whereNull($c)->orWhere($c, '=', ''));
            }
        }
    }

    // ── Miembros ────────────────────────────────────────────────────────

    public function count(array $spec): int
    {
        $spec = $this->normalizeSpec($spec);
        if ($spec['entity'] === 'both') {
            return count($this->bothKeys($spec));
        }

        return ($spec['entity'] === 'leads' ? $this->leadQuery($spec) : $this->customerQuery($spec))->count();
    }

    /** Conteo en caché (~5 min) por definición; al recalcular guarda la foto en last_count. */
    public function cachedCount(Audience $audience): int
    {
        $key = 'audiences.count.' . $audience->id . '.' . $audience->specHash();

        return (int) Cache::remember($key, self::COUNT_CACHE_SECONDS, function () use ($audience) {
            $count = $this->count($audience->spec());
            DB::table('audiences')->where('id', $audience->id)->update(['last_count' => $count, 'last_computed_at' => now()]);
            $audience->last_count = $count;
            $audience->last_computed_at = now();

            return $count;
        });
    }

    /** Vista previa: conteo y primeros N miembros. */
    public function preview(array $spec, int $limit = 20): array
    {
        $spec = $this->normalizeSpec($spec);
        $page = $this->paginate($spec, '', $limit, 1);

        return [
            'count'   => $page->total(),
            'members' => collect($page->items())->map(fn ($r) => collect($r)->only(['type', 'type_label', 'id', 'name', 'company', 'email', 'phone', 'tags', 'url'])->all())->values()->all(),
            'rules'   => count($spec['rules']),
        ];
    }

    public function paginate(array $spec, string $search = '', int $perPage = 25, ?int $page = null): LengthAwarePaginator
    {
        $spec = $this->normalizeSpec($spec);
        $page ??= LengthAwarePaginator::resolveCurrentPage();

        if ($spec['entity'] === 'both') {
            $keys = $this->bothKeys($spec, $search);
            $slice = array_slice($keys, ($page - 1) * $perPage, $perPage);

            return new LengthAwarePaginator($this->rowsForKeys($slice), count($keys), $perPage, $page, [
                'path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => 'page',
            ]);
        }

        if ($spec['entity'] === 'leads') {
            return $this->leadQuery($spec, $search)->with('tags')->orderByDesc('leads.id')
                ->paginate($perPage, ['leads.*'], 'page', $page)
                ->through(fn (Lead $l) => $this->leadRow($l));
        }

        return $this->customerQuery($spec, $search)->with(['tags', 'customer_addresses'])->orderByDesc('customers.id')
            ->paginate($perPage, ['customers.*'], 'page', $page)
            ->through(fn (Customer $c) => $this->customerRow($c));
    }

    /** Todos los miembros, en lotes (para exportar y sincronizar). */
    public function rows(array $spec, string $search = ''): LazyCollection
    {
        $spec = $this->normalizeSpec($spec);

        return LazyCollection::make(function () use ($spec, $search) {
            if ($spec['entity'] === 'both') {
                foreach (array_chunk($this->bothKeys($spec, $search), 500) as $chunk) {
                    yield from $this->rowsForKeys($chunk);
                }

                return;
            }

            if ($spec['entity'] === 'customers') {
                foreach ($this->customerQuery($spec, $search)->with(['tags', 'customer_addresses'])->select('customers.*')->lazyByIdDesc(500, 'customers.id', 'id') as $c) {
                    yield $this->customerRow($c);
                }

                return;
            }

            foreach ($this->leadQuery($spec, $search)->with('tags')->select('leads.*')->lazyByIdDesc(500, 'leads.id', 'id') as $l) {
                yield $this->leadRow($l);
            }
        });
    }

    /**
     * Llaves [type, id] de una audiencia "Ambos", sin personas repetidas: primero los clientes y luego
     * los leads que no están ligados a uno de esos clientes ni comparten correo o teléfono con alguien ya incluido.
     */
    private function bothKeys(array $spec, string $search = ''): array
    {
        $seen = ['customer' => [], 'email' => [], 'phone' => []];
        $keys = [];
        $remember = function (?string $email, ?string $phone) use (&$seen) {
            if ($email) {
                $seen['email'][$email] = true;
            }
            if ($phone) {
                $seen['phone'][$phone] = true;
            }
        };

        foreach ($this->customerQuery($spec, $search)->orderByDesc('customers.id')->toBase()->get(['customers.id', 'customers.email', 'customers.phone']) as $c) {
            $email = self::normalizeEmail($c->email);
            $phone = LeadService::normalizePhone($c->phone);
            if (($email && isset($seen['email'][$email])) || ($phone && isset($seen['phone'][$phone]))) {
                continue;
            }
            $seen['customer'][$c->id] = true;
            $remember($email, $phone);
            $keys[] = ['customer', (int) $c->id];
        }

        $leads = $this->leadQuery($spec, $search)->orderByDesc('leads.id')->toBase()
            ->get(['leads.id', 'leads.customer_id', 'leads.contact_email', 'leads.phone_normalized', 'leads.whatsapp_normalized', 'leads.contact_phone']);
        foreach ($leads as $l) {
            $email = self::normalizeEmail($l->contact_email);
            $phone = $l->phone_normalized ?: ($l->whatsapp_normalized ?: LeadService::normalizePhone($l->contact_phone));
            if (($l->customer_id && isset($seen['customer'][$l->customer_id]))
                || ($email && isset($seen['email'][$email]))
                || ($phone && isset($seen['phone'][$phone]))) {
                continue;
            }
            $remember($email, $phone);
            $keys[] = ['lead', (int) $l->id];
        }

        return $keys;
    }

    private function rowsForKeys(array $keys): array
    {
        $customerIds = array_column(array_filter($keys, fn ($k) => $k[0] === 'customer'), 1);
        $leadIds = array_column(array_filter($keys, fn ($k) => $k[0] === 'lead'), 1);
        $customers = $customerIds ? Customer::with(['tags', 'customer_addresses'])->whereIn('id', $customerIds)->get()->keyBy('id') : collect();
        $leads = $leadIds ? Lead::with('tags')->whereIn('id', $leadIds)->get()->keyBy('id') : collect();

        $rows = [];
        foreach ($keys as [$type, $id]) {
            if ($type === 'customer' && ($c = $customers->get($id))) {
                $rows[] = $this->customerRow($c);
            } elseif ($type === 'lead' && ($l = $leads->get($id))) {
                $rows[] = $this->leadRow($l);
            }
        }

        return $rows;
    }

    public function leadRow(Lead $lead): array
    {
        $phone = $lead->phone_normalized ?: ($lead->whatsapp_normalized ?: LeadService::normalizePhone($lead->contact_phone ?: $lead->contact_whatsapp));
        [$first, $last] = self::splitName((string) $lead->contact_name);

        return [
            'type'        => 'lead',
            'type_label'  => 'Lead',
            'id'          => $lead->id,
            'name'        => $lead->contact_name ?: $lead->display_name,
            'company'     => $lead->contact_company,
            'email'       => self::normalizeEmail($lead->contact_email),
            'phone'       => $phone,
            'tags'        => $this->tagList($lead),
            'url'         => route('admin.leads-inbox.index', ['lead' => $lead->id]),
            'customer_id' => $lead->customer_id,
            'first_name'  => $first,
            'last_name'   => $last,
            'country'     => self::countryFromPhone($phone),
            'zip'         => '',
        ];
    }

    public function customerRow(Customer $customer): array
    {
        $phone = LeadService::normalizePhone($customer->phone);
        $addresses = $customer->relationLoaded('customer_addresses') ? $customer->customer_addresses : collect();
        $address = $addresses->firstWhere('is_default', true) ?? $addresses->first();

        return [
            'type'        => 'customer',
            'type_label'  => 'Cliente',
            'id'          => $customer->id,
            'name'        => trim($customer->first_name . ' ' . $customer->last_name) ?: ($customer->email ?: 'Cliente #' . $customer->id),
            'company'     => $customer->company ?: null,
            'email'       => self::normalizeEmail($customer->email),
            'phone'       => $phone,
            'tags'        => $this->tagList($customer),
            'url'         => route('admin.clients.information', $customer->id),
            'customer_id' => $customer->id,
            'first_name'  => trim((string) $customer->first_name),
            'last_name'   => trim((string) $customer->last_name),
            'country'     => self::countryCode($address?->country) ?: self::countryFromPhone($phone),
            'zip'         => trim((string) ($address?->postal_code ?? '')),
        ];
    }

    private function tagList($model): array
    {
        if (! method_exists($model, 'tags')) {
            return [];
        }

        return $model->tags->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'color' => $t->color])->values()->all();
    }

    // ── Sincronizar con Email marketing ─────────────────────────────────

    /**
     * Clientes que pueden ser miembros de una lista de correo: los clientes de la audiencia y los
     * leads ligados a un cliente. Los leads sin cliente no pueden ser miembros (se cuentan aparte).
     *
     * @return array{customer_ids: int[], skipped_leads: int, without_email: int}
     */
    public function emailListTargets(array $spec): array
    {
        $ids = [];
        $skipped = 0;
        foreach ($this->rows($spec) as $row) {
            if ($row['type'] === 'customer') {
                $ids[$row['id']] = true;
            } elseif ($row['customer_id']) {
                $ids[(int) $row['customer_id']] = true;
            } else {
                $skipped++;
            }
        }
        $ids = array_keys($ids);
        $withoutEmail = $ids ? Customer::whereIn('id', $ids)->where(fn ($q) => $q->whereNull('email')->orWhere('email', ''))->count() : 0;

        return ['customer_ids' => $ids, 'skipped_leads' => $skipped, 'without_email' => $withoutEmail];
    }

    // ── Normalización para exportar (Customer Match) ────────────────────

    public static function normalizeEmail(?string $email): ?string
    {
        $e = mb_strtolower(trim((string) $email));

        return $e !== '' ? $e : null;
    }

    public static function normalizeName(?string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', mb_strtolower((string) $name)));
    }

    /** Valor normalizado y luego SHA-256 (hex). Vacío se queda vacío. */
    public static function hash(?string $normalized): string
    {
        return ($normalized === null || $normalized === '') ? '' : hash('sha256', $normalized);
    }

    public static function splitName(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name), 2);

        return [$parts[0] ?? '', $parts[1] ?? ''];
    }

    public static function countryFromPhone(?string $e164): string
    {
        return match (true) {
            ! $e164 => '',
            str_starts_with($e164, '+52') => 'MX',
            str_starts_with($e164, '+1') => 'US',
            default => '',
        };
    }

    public static function countryCode(?string $country): string
    {
        $c = mb_strtolower(trim((string) $country));
        if ($c === '') {
            return '';
        }
        if (preg_match('/^[a-z]{2}$/', $c)) {
            return strtoupper($c);
        }

        return match (true) {
            str_contains($c, 'méx') || str_contains($c, 'mex') => 'MX',
            str_contains($c, 'estados unidos') || in_array($c, ['usa', 'eua', 'eeuu', 'united states'], true) => 'US',
            default => '',
        };
    }

    /** Fila Customer Match (Email, Phone, First Name, Last Name, Country, Zip); con $hash, SHA-256 en los datos personales. */
    public static function customerMatchRow(array $row, bool $hash): array
    {
        $email = self::normalizeEmail($row['email'] ?? null) ?? '';
        $phone = (string) ($row['phone'] ?? '');
        $first = self::normalizeName($row['first_name'] ?? '');
        $last = self::normalizeName($row['last_name'] ?? '');

        if ($hash) {
            return [self::hash($email), self::hash($phone), self::hash($first), self::hash($last), $row['country'] ?? '', $row['zip'] ?? ''];
        }

        return [$email, $phone, trim((string) ($row['first_name'] ?? '')), trim((string) ($row['last_name'] ?? '')), $row['country'] ?? '', $row['zip'] ?? ''];
    }
}
