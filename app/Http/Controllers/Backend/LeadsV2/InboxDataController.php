<?php

namespace App\Http\Controllers\Backend\LeadsV2;

use App\Http\Controllers\Backend\Crm\LeadContactLookupController;
use App\Http\Controllers\Backend\Crm\LeadInboxController;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadQuickReply;
use App\Models\Quote;
use App\Models\Tag;
use App\Support\ContactTags;
use App\Support\EmailBodyFormatter;
use App\Support\LeadChannels;
use App\Support\LeadLog;
use App\Support\LeadStages;
use App\Support\PhoneFormat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Datos del Inbox de correo / Inbox de entrada v2 (InboxCorreo-vista / InboxEntrada-vista).
 *
 * No repite consultas: llama a LeadInboxController::index() de la bandeja clásica con los mismos filtros
 * (?source, ?chip, ?q, ?tag, ?lead) y toma los datos que esa vista recibe (lista, conteos, KPIs, lead
 * seleccionado, línea de tiempo, estado de WhatsApp, compositor de correo, cotizaciones). Aquí solo se les da
 * la forma que pinta public/js/admin/sap/leads-inbox.js. Lo que no tiene fuente real va como null y la vista
 * muestra «—».
 */
class InboxDataController extends Controller
{
    public const BOXES = [Lead::INBOX_ENTRADA, Lead::INBOX_CORREO];

    /** Colores de la Bitácora (los mismos de admin.leads-inbox._log y del diseño). */
    private const LOG_DOT = [
        'origen' => '#f97316', 'sitio' => '#6b7280', 'whatsapp' => '#1f9d55', 'correo' => '#2b6cb0', 'llamada' => '#b7791f',
        'asignacion' => '#f97316', 'etapa' => '#f97316', 'estado' => '#f97316', 'cliente' => '#1f9d55', 'nota' => '#b7791f',
        'tarea' => '#2b6cb0', 'contacto' => '#6b7280', 'sistema' => '#6b7280',
    ];

    public function data(Request $request, string $box): JsonResponse
    {
        return response()->json($this->payload($request, $box))->header('Cache-Control', 'no-store');
    }

    /** Todo lo que pinta la vista: lista + conteos + (si hay) el lead seleccionado. */
    public function payload(Request $request, string $box): array
    {
        $box = in_array($box, self::BOXES, true) ? $box : Lead::INBOX_ENTRADA;
        $request->query->set('inbox', $box);
        $request->query->remove('view');
        $request->merge(['inbox' => $box, 'view' => 'bandeja']);
        // El chip «Todos» y el canal «Todos» vienen vacíos.
        foreach (['source', 'chip', 'q', 'tag', 'lead'] as $k) {
            if ($request->query($k) === '') {
                $request->query->remove($k);
            }
        }

        /** @var \Illuminate\View\View $view */
        $view = app(LeadInboxController::class)->index($request);
        $d = $view->getData();
        $user = $request->user();

        $rowStages = LeadStages::defaultPipeline()?->stages()->get() ?? collect();
        $rows = collect($d['leads'])->map(fn (Lead $l) => $this->row($l, $rowStages))->values()->all();

        $tagOptions = Tag::where(fn ($q) => $q->whereHas('leads')->orWhereHas('customers', fn ($c) => $c->whereIn('customers.id', Lead::query()->select('customer_id')->whereNotNull('customer_id'))))->orderBy('name')->get(['id', 'name', 'color'])
            ->map(fn (Tag $t) => ContactTags::payload($t))->values()->all();

        $selected = $d['selected'] ?? null;

        return [
            'box'     => $box,
            'filters' => [
                'source' => $box === Lead::INBOX_ENTRADA ? (string) $request->query('source', '') : '',
                'chip'   => (string) $request->query('chip', ''),
                'q'      => (string) $request->query('q', ''),
                'tag'    => (string) $request->query('tag', ''),
            ],
            'counts' => [
                'inboxes' => [
                    Lead::INBOX_ENTRADA => (int) ($d['inboxCounts'][Lead::INBOX_ENTRADA]['nuevos'] ?? 0),
                    Lead::INBOX_CORREO  => (int) ($d['inboxCounts'][Lead::INBOX_CORREO]['nuevos'] ?? 0),
                ],
                'open'     => (int) ($d['inboxCounts'][$box]['abiertos'] ?? 0),
                'tiles'    => $d['channels'],
                'chips'    => $d['chipCounts'],
                'closable' => Lead::supportsInboxClose(),
            ],
            'kpis' => [
                'sin_atender' => (int) ($d['kpis']['sin_atender'] ?? 0),
                // Promedio real de 30 días (created_at → first_contact_at); sin datos = «—».
                'primera'     => isset($d['kpis']['primera_respuesta_min']) ? $this->minutes((int) $d['kpis']['primera_respuesta_min']) : null,
            ],
            'tagOptions' => $tagOptions,
            'users'      => collect($d['users'])->map(fn ($u) => ['id' => $u->id, 'name' => trim($u->first_name . ' ' . $u->last_name)])->values()->all(),
            'rows'       => $rows,
            'selected'   => $selected ? $this->detail($selected, $d, $user) : null,
        ];
    }

    private function minutes(int $min): string
    {
        return $min >= 60 ? intdiv($min, 60) . ' h ' . str_pad((string) ($min % 60), 2, '0', STR_PAD_LEFT) . ' min' : $min . ' min';
    }

    /** Renglón de la lista (panel izquierdo). */
    private function row(Lead $l, $rowStages): array
    {
        $cc = LeadChannels::for($l);

        return [
            'id'        => $l->id,
            'name'      => $l->display_name,
            'source'    => $l->source,
            'srcLabel'  => $l->source_label,
            'time'      => $l->preview_at ? $l->preview_at->diffForHumans(null, true, true) : '',
            'prev'      => $l->preview ?: '—',
            'unread'    => $l->status === 'nuevo',
            'hot'       => (bool) $l->reply_pending_at,
            'hotAgo'    => $l->reply_pending_at ? $l->reply_pending_at->diffForHumans(null, true, true) : '',
            'closed'    => Lead::supportsInboxClose() && $l->inbox_closed_at ? $l->inbox_closed_at->format('d/m/Y H:i') : '',
            'stage'     => LeadStages::current($l, $rowStages)?->name ?? $l->status_label,
            'tags'      => $l->relationLoaded('tags') ? array_merge($l->tags->map(fn (Tag $t) => ContactTags::payload($t))->values()->all(), self::customerTags($l)) : [],
            'ch'        => ['wa' => $cc['whatsapp'], 'tel' => $cc['phone'], 'mail' => $cc['email'], 'label' => LeadChannels::label($cc)],
            'who'       => $l->assignee ? self::initials($l->assignee->full_name) : '—',
            'whoName'   => $l->assignee ? $l->assignee->full_name : 'Sin asignar',
        ];
    }

    /** Etiquetas del cliente ligado que el lead no tiene: se leen de ahí, no se copian. */
    private static function customerTags(Lead $l): array
    {
        return $l->customer_id && $l->customer
            ? $l->customer->tags->whereNotIn('id', $l->tags->pluck('id')->all())->map(fn (Tag $t) => ContactTags::payload($t))->values()->all()
            : [];
    }

    /** Lead seleccionado: encabezado, conversación, compositor y ficha (panel derecho). */
    private function detail(Lead $sel, array $d, $user): array
    {
        $sel->loadMissing(['tags', 'customer.tags', 'deals.quotes', 'deals.stage', 'noteEntries.author']);
        if (Lead::supportsInboxClose()) {
            $sel->loadMissing('inboxCloser');
        }
        $wa = $d['wa'] ?? [];
        $mail = $d['emailCompose'] ?? [];
        $cc = LeadChannels::for($sel);
        $lidPhone = fn (?string $n) => LeadInboxController::isLidNumber($sel, $n);

        $stages = LeadStages::stages($sel);
        $cur = LeadStages::current($sel, $stages);
        $customer = $sel->customer_id ? $sel->customer : null;
        $click = $sel->click_identifier;
        // Lo que el lead no trae se toma del cliente ligado, y la ficha lo dice.
        $web = $sel->contact_website ?: (string) optional($customer)->website;
        $canal = $sel->channel_label ?: optional($customer)->channel_label;
        $can = fn (string $m, string $a = 'view') => (bool) $user?->hasPermission($m, $a);

        // Ventana de 24 h (misma cuenta que la bandeja clásica).
        $winMin = ($wa['window_open'] ?? false) && ($wa['window_until'] ?? null) ? max(0, (int) now()->diffInMinutes($wa['window_until'], false)) : 0;
        $waChannel = $wa['channel'] ?? null;
        $phoneDigits = ! $lidPhone($sel->whatsapp_target) ? preg_replace('/\D+/', '', (string) $sel->whatsapp_target) : '';

        $deals = $customer ? $sel->deals : collect();
        $quotes = $d['leadQuotes'] ?? null; // null = sin permiso de cotizaciones

        $closedAt = Lead::supportsInboxClose() && $sel->inbox_closed_at ? $sel->inbox_closed_at : null;

        return [
            'id'       => $sel->id,
            'name'     => $sel->display_name,
            'subtitle' => $sel->contact_company ?: optional($customer)->company ?: ($customer ? 'Cliente' : 'Sin identificar'),
            'inbox'    => Lead::inboxOf($sel->source),
            'ch'       => ['wa' => $cc['whatsapp'], 'tel' => $cc['phone'], 'mail' => $cc['email'], 'label' => LeadChannels::label($cc)],
            'closed'   => (bool) $closedAt,
            'closedAt' => $closedAt ? $closedAt->format('d/m/Y H:i') . ($sel->relationLoaded('inboxCloser') && $sel->inboxCloser ? ' por ' . $sel->inboxCloser->first_name : '') : '',
            'closable' => Lead::supportsInboxClose(),
            'assignee' => $sel->assigned_to ? (string) $sel->assigned_to : '',
            'me'       => (string) ($user?->id ?? ''),

            // Contacto
            'company'  => $sel->contact_company ?: optional($customer)->company ?: null,
            'position' => $sel->contact_position ?: null,
            'phone'    => $lidPhone($sel->contact_phone) ? 'sin número' : ($sel->contact_phone ? PhoneFormat::pretty($sel->contact_phone) : null),
            'tel'      => $sel->contact_phone && ! $lidPhone($sel->contact_phone) ? $sel->contact_phone : '',
            'waNumber' => ($wa['lid'] ?? false) && (! $sel->whatsapp_display || $lidPhone($sel->whatsapp_display))
                ? 'sin número' : ($sel->whatsapp_display ? PhoneFormat::pretty($sel->whatsapp_display) : null),
            'waDigits' => $phoneDigits,
            'email'    => $sel->contact_email ?: null,
            'web'      => $web !== '' ? preg_replace('#^https?://(www\.)?#i', '', rtrim($web, '/')) : null,
            'webUrl'   => $web,
            'webCust'  => $web !== '' && ! $sel->contact_website,
            'contact'  => [
                'name' => (string) $sel->contact_name, 'position' => (string) $sel->contact_position,
                'company' => (string) ($sel->contact_company ?: optional($customer)->company), 'phone' => (string) $sel->contact_phone,
                'whatsapp' => (string) $sel->contact_whatsapp, 'email' => (string) $sel->contact_email, 'website' => (string) $sel->contact_website,
            ],
            'matches'  => collect(LeadContactLookupController::matchesFor($sel))->map(fn ($items, $label) => [
                'l' => $label,
                'items' => collect($items)->map(fn ($it) => [
                    'type' => $it['type'], 't' => $it['title'] . (! empty($it['extra']) ? ' · ' . $it['extra'] : ''), 'sub' => $it['subtitle'], 'url' => $it['url'],
                ])->values()->all(),
            ])->values()->all(),
            'tags'     => $sel->tags->map(fn (Tag $t) => ContactTags::payload($t))->values()->all(),
            'custTags' => self::customerTags($sel),

            // Lead
            'stages'   => $stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'lost' => (bool) $s->is_lost, 'won' => (bool) $s->is_won])->values()->all(),
            'stageId'  => $cur?->id,
            'stage'    => $cur?->name ?? $sel->status_label,
            'created'  => optional($sel->created_at)->format('d/m/Y H:i'),

            // Negocio
            'customer' => $customer ? [
                'id' => $customer->id, 'name' => trim($customer->first_name . ' ' . $customer->last_name) ?: null,
                'company' => $customer->company ?: null, 'email' => $customer->email ?: null,
                'url' => Route::has('admin.clients.information') ? route('admin.clients.information', $customer->id) : null,
            ] : null,
            'custDraft' => [
                'full_name' => trim(preg_replace('/^(Ing|Lic|Sr|Sra|Dr|Dra|Arq)\.?\s+/iu', '', (string) $sel->contact_name)),
                'company' => (string) $sel->contact_company, 'email' => (string) $sel->contact_email,
                'phone' => (string) $sel->contact_phone, 'rfc' => '', 'website' => (string) $sel->contact_website,
            ],
            'deals'    => $deals->map(fn ($deal) => [
                'id' => $deal->id, 'folio' => $deal->folio, 'name' => $deal->name, 'stage' => $deal->stage?->name ?? '—',
                'amt' => '$' . number_format((float) $deal->amount, 2) . ' ' . ($deal->currency ?: 'MXN'),
                'url' => Route::has('admin.deals.show') ? route('admin.deals.show', $deal->id) : null,
                'newQuote' => Route::has('admin.quotes.create') ? route('admin.quotes.create', ['customer_id' => $sel->customer_id, 'deal_id' => $deal->id, 'embed' => 1]) : null,
                'quotes' => $deal->quotes->sortByDesc(fn ($q) => $q->pivot->id ?? $q->id)->values()->map(fn (Quote $q) => [
                    'id' => $q->id, 'n' => $q->quote_number,
                    'meta' => '$' . number_format((float) $q->total, 2) . ' ' . ($q->currency ?: 'MXN') . ' · ' . Quote::statusLabel((string) $q->status),
                    'url' => Route::has('admin.quotes.show') ? route('admin.quotes.show', $q) : null,
                ])->all(),
            ])->values()->all(),
            'dealPlaceholder' => $customer ? 'Negocio - ' . ($customer->company ?: trim($customer->first_name . ' ' . $customer->last_name)) : '',

            // Origen
            'origin' => [
                'canal'  => $canal,
                'canalCust' => $canal && ! $sel->channel_label,
                'pagina' => $sel->channel_page,
                'fuente' => $sel->source_label . ($sel->utm_source ? ' · ' . $sel->utm_source : ''),
                'camp'   => $sel->utm_campaign ?: null,
                'kw'     => $sel->utm_term ?: null,
                'gclid'  => $click ? 'Sí · ' . strtoupper($click['type'] ?? '') : 'No',
            ],

            // Cotizaciones del cliente (null = sin permiso: la tarjeta no se pinta, como en la clásica)
            'cquotes' => $quotes === null ? null : $quotes->map(function (Quote $q) use ($sel, $can) {
                $qDeal = $q->relationLoaded('deals') ? $q->deals->first() : null;

                return [
                    'id' => $q->id, 'n' => $q->quote_number,
                    'url' => Route::has('admin.quotes.show') ? route('admin.quotes.show', $q) : null,
                    'total' => '$' . number_format((float) $q->total, 2) . ' ' . ($q->currency ?: 'MXN'),
                    'st' => Quote::statusLabel((string) $q->status),
                    'valid' => $q->valid_until ? $q->valid_until->format('d/m/Y') : '—',
                    'deal' => $qDeal ? ($qDeal->folio ?: '#' . $qDeal->id) : '',
                    'dealUrl' => $qDeal && Route::has('admin.deals.show') ? route('admin.deals.show', $qDeal) : null,
                    'following' => ! $qDeal && (int) $q->lead_id === (int) $sel->id,
                    'canFollow' => ! $qDeal && (int) $q->lead_id !== (int) $sel->id && $can('leads-inbox', 'create'),
                    'followUrl' => Route::has('admin.quotes.follow-up') ? route('admin.quotes.follow-up', $q) : null,
                ];
            })->values()->all(),

            'notes' => $sel->noteEntries->sortByDesc('id')->values()->map(fn ($n) => [
                'b' => $n->body,
                'meta' => ($n->author ? (trim($n->author->first_name . ' ' . $n->author->last_name) ?: $n->author->email) : 'Sistema') . ' · ' . $n->created_at?->format('d/m/Y H:i'),
            ])->all(),
            // Tareas sin terminar: las «Abierto» de la bandeja clásica más las «Pendiente» / «En Proceso»
            // (el diálogo «Nueva tarea del lead» del diseño deja elegir esos tres estados).
            'tasks' => collect($d['openTasks'] ?? [])
                ->concat($sel->relationLoaded('tasks') ? $sel->tasks->whereIn('status', ['pending', 'in_progress']) : [])
                ->unique('id')
                ->sortBy(fn ($t) => [$t->due_at ? 0 : 1, $t->due_at?->timestamp ?? 0, $t->id])
                ->values()->map(fn ($t) => [
                't' => $t->title, 'due' => $t->due_at ? $t->due_at->format('d/m/Y H:i') : 'sin fecha',
                'late' => (bool) ($t->due_at && $t->due_at->isPast()), 'who' => $t->assignee?->first_name ?? 'Sin responsable',
                'url' => Route::has('admin.tasks.show') ? route('admin.tasks.show', $t) : null,
            ])->all(),
            'log' => collect(array_reverse(LeadLog::for($sel)))->map(fn ($e) => [
                'dot' => self::LOG_DOT[$e['kind']] ?? '#6b7280', 'at' => $e['at']->format('d/m/Y H:i'),
                't' => $e['title'], 'd' => $e['detail'], 'by' => $e['by'],
            ])->values()->all(),

            // Conversación y compositor
            'thread' => $this->thread($sel, $d['timeline'] ?? []),
            'wa' => [
                'ready' => (bool) ($wa['ready'] ?? false),
                'reason' => $wa['reason'] ?? 'WhatsApp no está disponible para este lead.',
                'channel' => $waChannel,
                'channelLabel' => $wa['channel_label'] ?? null,
                'windowRequired' => (bool) ($wa['window_required'] ?? true),
                'windowOpen' => (bool) ($wa['window_open'] ?? false),
                'winMin' => $winMin,
                'templates' => (bool) ($wa['templates'] ?? false),
                'isQr' => (bool) ($wa['is_qr'] ?? false),
                'number' => ! empty($wa['number']) ? PhoneFormat::pretty($wa['number']) : null,
                'firstName' => LeadQuickReply::firstName(trim((string) $sel->contact_name)),
                // Menú del clip: cotizaciones del cliente que se pueden mandar en PDF, primero las de un negocio
                // (null = no aplica: sin WhatsApp QR o sin permiso de cotizaciones; el clip abre directo los archivos).
                'quotes' => ! empty($wa['is_qr']) && $quotes !== null && class_exists(\App\Services\QuotePdfService::class)
                    ? array_map(fn ($q) => [
                        'id' => $q['id'], 'n' => $q['number'], 'file' => $q['file_name'], 'deal' => $q['deal_label'],
                        'st' => $q['status_label'], 'total' => $q['total_label'],
                    ], app(\App\Services\QuotePdfService::class)->customerMenu($sel->customer_id))
                    : null,
            ],
            'quick' => self::pairs(LeadQuickReply::forChannel($waChannel === 'qr' ? 'wa_qr' : 'wa_api', $sel)),
            'mailQuick' => self::pairs(LeadQuickReply::forChannel('email', $sel)),
            'mail' => [
                'canSend' => (bool) ($mail['can_send'] ?? false),
                'reason' => $mail['reason'] ?? null,
                'to' => (string) ($mail['to'] ?? ''),
                'subject' => (string) ($mail['subject'] ?? ''),
                'isReply' => ! empty($mail['in_reply_to']),
                'from' => (string) ($mail['from'] ?? ''),
                'signature' => (string) ($mail['signature'] ?? ''),
                'templates' => array_map(fn ($t) => ['v' => $t['id'], 't' => $t['name']], $mail['templates'] ?? []),
                'quotes' => array_map(fn ($q) => ['id' => $q['id'], 'n' => $q['number'], 'st' => $q['status_label'], 'total' => $q['total_label']], $mail['quotes'] ?? []),
                'task' => $mail['open_task'] ?? null,
            ],
        ];
    }

    /** @return array<int, array{l:string,text:string}> */
    private static function pairs(array $replies): array
    {
        $out = [];
        foreach ($replies as $label => $text) {
            $out[] = ['l' => (string) $label, 'text' => (string) $text];
        }

        return $out;
    }

    /**
     * Conversación en orden cronológico, con separadores de día, como la bandeja clásica: solo mensajes
     * (WhatsApp, correo), notas, el renglón «Lead creado» y «Ver mensajes anteriores»; lo demás vive en la Bitácora.
     */
    private function thread(Lead $sel, array $timeline): array
    {
        $out = [];
        $lastDay = null;
        $hasCustomer = (bool) $sel->customer_id;
        foreach (array_reverse($timeline) as $ev) {
            $t = $ev['type'] ?? 'lead';
            /** @var Carbon|null $at */
            $at = $ev['at'] ?? null;
            if (! in_array($t, ['whatsapp', 'correo', 'nota', 'lead', 'more'], true)) {
                continue;
            }
            if ($t !== 'more' && $at && $at->getTimestamp() > 0) {
                $key = $at->format('Y-m-d');
                if ($key !== $lastDay) {
                    $lastDay = $key;
                    $out[] = ['k' => 'day', 't' => $at->isToday() ? 'Hoy' : ($at->isYesterday() ? 'Ayer' : $at->format('d/m/Y'))];
                }
            }
            if ($t === 'lead') {
                $out[] = ['k' => 'ev', 't' => 'Lead creado · ' . $sel->source_label, 'at' => $at ? $at->format('H:i') : ''];
                continue;
            }
            if ($t === 'more') {
                $out[] = ['k' => 'more', 't' => $ev['title'] ?? 'Ver mensajes anteriores'];
                continue;
            }

            $out_ = ! empty($ev['out']);
            $item = [
                'k' => 'msg', 'ch' => $t, 'out' => $out_, 'at' => $at ? $at->format('H:i') : '',
                'title' => '', 'body' => '', 'hidden' => '', 'media' => null, 'files' => [], 'acts' => [], 'by' => '', 'ack' => $ev['ack'] ?? null,
            ];
            if ($t === 'correo') {
                $item['title'] = (string) ($ev['title'] ?? '');
                $split = EmailBodyFormatter::split((string) ($ev['body'] ?? ''));
                $item['body'] = $split['main'];
                $item['hidden'] = $split['hidden'];
                $item['files'] = collect($ev['files'] ?? [])->map(fn ($f) => [
                    'n' => $f['name'],
                    's' => $f['size'] >= 1048576 ? number_format($f['size'] / 1048576, 1) . ' MB' : max(1, (int) round($f['size'] / 1024)) . ' KB',
                    'url' => $f['available'] ? route('admin.leads-inbox.email.attachment', [$sel->id, $f['id']]) : null,
                ])->values()->all();
                $isOut = ($ev['dir'] ?? null) === 'out' || $out_;
                if ($isOut) {
                    $item['by'] = ! empty($ev['sent_by']) ? 'Enviado por ' . $ev['sent_by'] : (($ev['source'] ?? null) === 'external' ? 'Registrado desde Enviados' : '');
                } else {
                    $hint = $hasCustomer ? '' : 'Primero hay que agregar al lead como cliente';
                    if ($sel->deal_id) {
                        $item['acts'][] = ['t' => 'Ver negocio', 'tip' => '', 'href' => Route::has('admin.deals.show') ? route('admin.deals.show', $sel->deal_id) : null];
                    } else {
                        $item['acts'][] = ['t' => $hasCustomer ? 'Crear negocio' : 'Negocio desde correo', 'tip' => $hint,
                            'post' => route('admin.leads-inbox.email.deal', $sel), 'email_id' => $ev['email_id'] ?? null];
                    }
                    $item['acts'][] = ['t' => $hasCustomer ? 'Crear cotización' : 'Cotización desde correo', 'tip' => $hint,
                        'href' => route('admin.leads-inbox.email.quote', array_filter(['lead' => $sel->id, 'email_id' => $ev['email_id'] ?? null]))];
                }
            } elseif ($t === 'nota') {
                $item['title'] = 'Nota interna' . (! empty($ev['title']) ? ' de ' . Str::after((string) $ev['title'], 'Nota de ') : '') . ' · solo equipo';
                $item['body'] = (string) ($ev['body'] ?? '');
            } else {
                $item['body'] = (string) ($ev['body'] ?? '');
                $item['media'] = $ev['media'] ?? null;
            }
            $out[] = $item;
        }

        return $out;
    }

    public static function initials(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
        $parts = array_values(array_filter($parts, fn ($p) => preg_match('/\pL/u', $p) && ! str_ends_with($p, '.')));
        if (! $parts) {
            return '?';
        }

        return mb_strtoupper(mb_substr($parts[0], 0, 1) . (count($parts) > 1 ? mb_substr($parts[1], 0, 1) : ''));
    }
}
