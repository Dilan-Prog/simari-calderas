<?php

namespace App\Http\Controllers\Backend\AudiencesV2;

use App\Http\Controllers\Controller;
use App\Models\Audience;
use App\Models\AudienceMember;
use App\Models\Customer;
use App\Models\Lead;
use App\Services\AudienceBuilder;
use App\Services\AudienceMembership;
use App\Support\LeadChannels;
use App\Support\LeadStages;
use App\Support\SapLeadsUi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Audiencias v2 — sección «Miembros» de la ficha (AUD-EXT del diseño: tabla con Nombre · empresa, Canal, Bandeja,
 * Correo, WhatsApp, Etapa, Último mensaje y Agregado / Origen) y la ayuda de búsqueda «Agregar desde Inbox (F4)».
 * Personalizadas: sus filas de audience_members (agregar / quitar con App\Services\AudienceMembership).
 * Dinámicas: una muestra de los primeros miembros que da AudienceBuilder (origen «Por regla»).
 */
class MembersController extends Controller
{
    public const MANUAL_LIMIT = 500;
    public const SAMPLE_LIMIT = 50;
    public const F4_LIMIT = 100;

    public function __construct(private AudienceBuilder $builder)
    {
    }

    public function index(Audience $audience): JsonResponse
    {
        return response()->json(self::payload($audience, $this->builder));
    }

    /** Filas y totales de la sección Miembros (también los usa la ficha al pintarse). */
    public static function payload(Audience $a, AudienceBuilder $builder): array
    {
        if ($a->isManual()) {
            $total = $a->members()->count();
            $leads = $a->memberLeads()->with(['tags'])->orderByPivot('created_at', 'desc')->limit(self::MANUAL_LIMIT)->get();
            $customers = AudienceMember::supportsCustomers() ? $a->memberCustomers()->orderByPivot('created_at', 'desc')->limit(self::MANUAL_LIMIT)->get() : collect();
            $users = DB::table('users')->whereIn('id', $leads->concat($customers)->pluck('pivot.added_by')->filter()->unique()->all())->get(['id', 'first_name', 'last_name'])->keyBy('id');
            $added = function ($l) use ($users) {
                $p = $l->pivot;
                $who = $p->added_by && isset($users[$p->added_by]) ? Shape::userShort($users[$p->added_by]) : '—';

                return ($p->created_at ? Shape::shortDate($p->created_at) : '—') . ' · ' . $who;
            };
            // Los clientes llevan id negativo: así comparten la lista de miembros del formulario con los leads.
            $rows = $customers->map(fn (Customer $c) => self::customerRow($builder->customerRow($c), -$c->id, $added($c)))->concat(self::leadRows($leads, $added))->values();
            $withEmail = (int) DB::table('audience_members')->join('leads', 'leads.id', '=', 'audience_members.lead_id')->where('audience_id', $a->id)
                ->whereNotNull('leads.contact_email')->where('leads.contact_email', '!=', '')->count() + $customers->filter(fn ($c) => filled($c->email))->count();
            $withWa = (int) DB::table('audience_members')->join('leads', 'leads.id', '=', 'audience_members.lead_id')->where('audience_id', $a->id)
                ->where(fn ($q) => $q->where('leads.source', 'whatsapp')->orWhereNotNull('leads.whatsapp_conversation_id')
                    ->orWhere(fn ($x) => $x->whereNotNull('leads.contact_whatsapp')->where('leads.contact_whatsapp', '!=', '')))->count();

            return ['manual' => true, 'total' => $total, 'rows' => $rows, 'with_email' => $withEmail, 'with_wa' => $withWa, 'sample' => false];
        }

        $page = $builder->paginate($a->spec(), '', self::SAMPLE_LIMIT, 1);
        $items = collect($page->items());
        $leadIds = $items->where('type', 'lead')->pluck('id')->all();
        $leads = $leadIds ? Lead::with('tags')->whereIn('id', $leadIds)->get()->keyBy('id') : collect();
        $leadRows = self::leadRows($leads->values(), fn () => 'Por regla')->keyBy('id');
        $rows = $items->map(function ($r) use ($leadRows) {
            if ($r['type'] === 'lead') {
                return $leadRows->get($r['id']);
            }

            return self::customerRow($r, 'c' . $r['id'], 'Por regla');
        })->filter()->values();

        return [
            'manual' => false, 'total' => $page->total(), 'rows' => $rows,
            'with_email' => $rows->filter(fn ($r) => ! empty($r['email']))->count(),
            'with_wa' => $rows->filter(fn ($r) => ! empty($r['wa']))->count(),
            'sample' => true,
        ];
    }

    /** @param array $r fila de AudienceBuilder::customerRow */
    private static function customerRow(array $r, int|string $id, string $added): array
    {
        $s = Shape::SRC['cliente'];

        return [
            'id' => $id, 'lead_id' => null, 'name' => (string) $r['name'], 'company' => $r['company'] ?: '—',
            'src' => 'cliente', 'canal' => $s[0], 'cFg' => $s[1], 'cBg' => $s[2], 'cDot' => $s[3], 'inbox' => 'Clientes',
            'email' => $r['email'], 'wa' => null, 'stage' => 'Cliente', 'lastAt' => '', 'last' => '—', 'added' => $added, 'url' => $r['url'],
        ];
    }

    /** Filas de leads con canal, bandeja, etapa del embudo y último mensaje (mismo cálculo que la bandeja). */
    public static function leadRows(Collection $leads, callable $added): Collection
    {
        if ($leads->isEmpty()) {
            return collect();
        }
        $stages = LeadStages::defaultPipeline()?->stages()->get() ?? collect();
        $prev = self::previews($leads);

        return $leads->map(function (Lead $l) use ($stages, $prev, $added) {
            $s = Shape::SRC[$l->source] ?? Shape::SRC['manual'];
            $cc = LeadChannels::for($l);
            [$at, $text] = $prev[$l->id] ?? [null, ''];

            return [
                'id' => $l->id, 'lead_id' => $l->id,
                'name' => $l->display_name, 'company' => $l->contact_company ?: '—',
                'src' => $l->source ?: 'manual', 'canal' => $s[0], 'cFg' => $s[1], 'cBg' => $s[2], 'cDot' => $s[3],
                'inbox' => Shape::inboxLabel($l->source),
                'email' => $l->contact_email ?: null,
                'wa' => $cc['whatsapp'] ? ($l->whatsapp_display ?: ($l->whatsapp_target ?: 'WhatsApp')) : null,
                'stage' => LeadStages::current($l, $stages)?->name ?? $l->status_label,
                'lastAt' => $at ? $at->diffForHumans(null, true, true) . ' ·' : '',
                'last' => $text !== '' ? $text : '—',
                'closed' => Lead::supportsInboxClose() && $l->inbox_closed_at !== null,
                'added' => $added($l),
                'url' => self::leadUrl($l),
            ];
        })->values();
    }

    /** «Clic en el nombre abre la conversación en su bandeja»: Inbox v2 si está encendido; si no, la bandeja clásica. */
    public static function leadUrl(Lead $l): string
    {
        $box = Lead::inboxOf($l->source);
        if (Route::has('admin.leads-v2.inbox') && SapLeadsUi::inboxEnabled($box)) {
            return route('admin.leads-v2.inbox', ['box' => $box, 'lead' => $l->id]);
        }

        return route('admin.leads-inbox.index', ['lead' => $l->id]);
    }

    /**
     * Último mensaje por lead (WhatsApp, correo recibido, llamada o nota), con consultas por lote: el mismo criterio
     * que LeadInboxController::attachPreviews (privado), para que la columna diga lo mismo que la bandeja.
     *
     * @return array<int, array{0: ?Carbon, 1: string}>
     */
    public static function previews(Collection $leads): array
    {
        $ids = $leads->pluck('id')->all();
        $convIds = $leads->pluck('whatsapp_conversation_id')->filter()->unique()->values()->all();
        $latest = function (string $table, string $col, array $keys) {
            if (! $keys || ! \Illuminate\Support\Facades\Schema::hasTable($table)) {
                return collect();
            }
            $maxIds = DB::table($table)->whereIn($col, $keys)->groupBy($col)->selectRaw('max(id) as id')->pluck('id');

            return DB::table($table)->whereIn('id', $maxIds)->get()->keyBy($col);
        };
        $wa = $latest('whatsapp_messages', 'conversation_id', $convIds);
        $mail = $latest('lead_inbound_emails', 'lead_id', $ids);
        $call = $latest('lead_calls', 'lead_id', $ids);
        $note = $latest('lead_notes', 'lead_id', $ids);

        $out = [];
        foreach ($leads as $l) {
            $c = [];
            if ($m = $wa[$l->whatsapp_conversation_id] ?? null) {
                $c[] = [$m->sent_at ?? $m->created_at, $m->content ?: '(' . ($m->message_type ?: 'mensaje') . ')'];
            }
            if ($e = $mail[$l->id] ?? null) {
                $c[] = [$e->received_at ?? $e->created_at, trim(\App\Support\EmailBodyFormatter::preview($e->excerpt ?? '') ?: (string) ($e->subject ?? ''))];
            }
            if ($k = $call[$l->id] ?? null) {
                $c[] = [$k->started_at, 'Llamada ' . (($k->status ?? '') === 'perdida' ? 'perdida' : 'contestada') . (! empty($k->notes) ? ' · ' . $k->notes : '')];
            }
            if ($n = $note[$l->id] ?? null) {
                $c[] = [$n->created_at, 'Nota: ' . $n->body];
            }
            $c = array_values(array_filter($c, fn ($x) => filled($x[1])));
            usort($c, fn ($a, $b) => strtotime((string) $b[0]) <=> strtotime((string) $a[0]));
            $at = $c ? ($c[0][0] ? Carbon::parse($c[0][0]) : null) : null;
            $text = $c ? $c[0][1] : '';
            $out[$l->id] = [$at ?: ($l->last_activity_at ?: $l->created_at), Str::limit(trim(preg_replace('/\s+/', ' ', (string) $text)), 109, '…')];
        }

        return $out;
    }

    // ── Agregar / quitar (personalizadas) ─────────────────────────────────────

    public function add(Request $request, Audience $audience): JsonResponse
    {
        $data = $request->validate(['lead_ids' => ['required', 'array', 'min:1', 'max:1000'], 'lead_ids.*' => ['integer']],
            ['lead_ids.required' => 'Marca uno o más leads.', 'lead_ids.min' => 'Marca uno o más leads.']);
        try {
            $r = AudienceMembership::add($audience, $data['lead_ids'], 'audiencias', $request->user());
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $n = $r['added'];

        return response()->json($r + [
            'ok' => true, 'total' => $audience->members()->count(),
            'message' => $n . ($n === 1 ? ' lead agregado' : ' leads agregados') . ($r['already'] ? ' · ' . $r['already'] . ' ya eran miembros' : ''),
        ]);
    }

    public function remove(Request $request, Audience $audience): JsonResponse
    {
        $data = $request->validate(['lead_ids' => ['required', 'array', 'min:1', 'max:1000'], 'lead_ids.*' => ['integer']],
            ['lead_ids.required' => 'Selecciona uno o más miembros para quitarlos.']);
        if (! $audience->isManual()) {
            return response()->json(['message' => 'Las audiencias dinámicas no aceptan miembros a mano'], 422);
        }
        $n = AudienceMembership::remove($audience, $data['lead_ids']);

        return response()->json([
            'ok' => true, 'removed' => $n, 'total' => $audience->members()->count(),
            'message' => $n . ($n === 1 ? ' miembro quitado' : ' miembros quitados') . ' · el lead sigue en su bandeja',
        ]);
    }

    // ── F4 «Agregar desde Inbox…» ─────────────────────────────────────────────

    /**
     * Leads del Inbox de entrada y del Inbox de correo para «Agregar desde Inbox (F4)».
     * ?q= busca en nombre, empresa, correo y teléfono; ?ch= canal (origen del lead); ?open=1 solo conversaciones
     * abiertas; ?ent=1 / ?cor=1 el Origen de la audiencia (sin ninguno = las dos bandejas); ?audience= o
     * ?members[]= marcan quién ya es miembro.
     */
    public function valueHelp(Request $request): JsonResponse
    {
        $ent = $request->boolean('ent');
        $cor = $request->boolean('cor');
        $any = $ent || $cor;
        $okSrc = fn (string $src) => ! $any || ($src === 'correo' ? $cor : $ent);

        $pool = Lead::query();
        if ($any && ! ($ent && $cor)) {
            $pool->inbox($cor ? Lead::INBOX_CORREO : Lead::INBOX_ENTRADA);
        }
        if ($request->boolean('open')) {
            $pool->inboxActive();
        }

        $counts = (clone $pool)->toBase()->selectRaw('source, count(*) as n')->groupBy('source')->pluck('n', 'source')->map(fn ($n) => (int) $n)->all();
        $chans = [['', 'Todos']];
        foreach (['whatsapp', 'llamada', 'formulario', 'manual', 'correo', 'cotizacion'] as $src) {
            $chans[] = [$src, Shape::SRC[$src][0]];
        }
        $chans = array_map(fn ($c) => [
            'value' => $c[0], 'label' => $c[1],
            'n' => $c[0] === '' ? array_sum($counts) : ($counts[$c[0]] ?? 0),
            'allowed' => $c[0] === '' || $okSrc($c[0]),
            'tip' => $c[0] === '' || $okSrc($c[0]) ? 'Filtrar por canal: ' . $c[1] : 'Activa «' . ($c[0] === 'correo' ? 'Inbox de correo' : 'Inbox de entrada') . '» en Origen y canales para buscar aquí',
        ], $chans);

        $q = clone $pool;
        if (($ch = (string) $request->query('ch', '')) !== '') {
            $q->where('source', $ch);
        }
        if (($s = trim((string) $request->query('q', ''))) !== '') {
            $like = '%' . $s . '%';
            $q->where(fn ($w) => $w->where('contact_name', 'like', $like)->orWhere('contact_company', 'like', $like)
                ->orWhere('contact_email', 'like', $like)->orWhere('contact_phone', 'like', $like)
                ->orWhere('contact_whatsapp', 'like', $like)->orWhere('phone_normalized', 'like', $like));
        }
        $total = (clone $q)->count();
        $leads = $q->orderByDesc('last_activity_at')->orderByDesc('id')->limit(self::F4_LIMIT)->get();

        $members = [];
        if ($request->filled('audience') && ($a = Audience::find((int) $request->query('audience'))) && $a->isManual()) {
            $members = $a->members()->whereIn('lead_id', $leads->pluck('id'))->pluck('lead_id')->map(fn ($v) => (int) $v)->all();
        }
        foreach ((array) $request->query('members', []) as $m) {
            if (is_numeric($m)) {
                $members[] = (int) $m;
            }
        }
        $rows = self::leadRows($leads, fn () => '')->map(function ($r) use ($members) {
            $r['member'] = in_array($r['id'], $members, true);
            $r['contact'] = implode(' · ', array_filter([$r['wa'] ? 'WhatsApp' : '', $r['email'] ? 'correo' : ''])) ?: 'solo teléfono';

            return $r;
        });

        return response()->json(['rows' => $rows, 'total' => $total, 'limit' => self::F4_LIMIT, 'chans' => $chans]);
    }
}
