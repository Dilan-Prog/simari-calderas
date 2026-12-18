<?php

namespace App\Http\Controllers\Backend\DealsV2;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Models\DealStageHistory;
use App\Models\Goal;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\SystemLog;
use App\Models\Tag;
use App\Models\User;
use App\Support\DealsV2\DealRow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * Negocios — vista SAP (v2): Vista general «Negocios» (Negocios-vista.dc.html): Kanban, Lista (hoja ALV)
 * y Pronóstico, con el panel lateral del negocio. La página se pinta vacía y deals-list.js pide a data()
 * todo el pipeline elegido (abiertos, ganados y perdidos, como el Kanban clásico): filtros, indicadores
 * de la selección y vistas se calculan en el navegador con las mismas reglas que aquí (kpis()).
 *
 * Riesgo conocido: sin paginación, igual que DealController@index. Con los volúmenes de hoy (decenas o
 * pocos cientos de negocios por pipeline) es una sola consulta con relaciones precargadas.
 */
class ListController extends Controller
{
    public const MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    /** Campos que una etapa puede exigir para entrar (required_fields) y su nombre en pantalla. */
    public const FIELD_LABELS = [
        'amount' => 'Monto', 'expected_close_date' => 'Fecha de cierre', 'owner_id' => 'Responsable', 'customer_id' => 'Cliente',
        'contact_id' => 'Contacto', 'source' => 'Origen', 'notes' => 'Notas', 'currency' => 'Moneda', 'name' => 'Nombre',
        'contact_snapshot_email' => 'Correo', 'contact_snapshot_phone' => 'Teléfono', 'company_snapshot' => 'Empresa',
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $pipelines = $this->pipelines();
        $openDeal = $request->filled('deal') ? Deal::query()->whereKey((int) $request->query('deal'))
            ->whereHas('pipeline', fn ($q) => $q->where('channel', Pipeline::CHANNEL_DEALS))->first() : null;
        $pipeline = $this->pickPipeline($pipelines, $request->query('pipeline_id'), $openDeal);
        $can = fn (string $a) => $user && $user->hasPermission('deals', $a);
        $view = in_array($request->query('vista'), ['kanban', 'lista', 'pronostico'], true) ? $request->query('vista') : 'kanban';

        $whatsapp = Route::has('admin.whatsapp-funnel.from-deal') && $user && $user->hasPermission('sales-funnel', 'view')
            ? route('admin.whatsapp-funnel.from-deal', ['deal' => '__ID__']) : null;

        $config = [
            'pipelineId' => $pipeline?->id,
            'view' => $view,
            'openDeal' => $openDeal?->id,
            'meId' => $user?->id,
            'canEdit' => $can('edit'),
            'canCreate' => $can('create'),
            'canDelete' => $can('delete'),
            'canQuote' => $user && $user->hasPermission('quotes', 'create'),
            'lostReasons' => array_values(config('deals.lost_reasons', [])),
            'stalledDays' => DealRow::stalledDays(),
            'urls' => [
                'index' => route('admin.deals-v2.index'),
                'data' => route('admin.deals-v2.data'),
                'summary' => route('admin.deals-v2.summary', ['deal' => '__ID__']),
                'move' => route('admin.deals-v2.move', ['deal' => '__ID__']),
                'close' => route('admin.deals-v2.close'),
                'bulk' => route('admin.deals-v2.bulk'),
                'create' => Route::has('admin.deals-v2.create') ? route('admin.deals-v2.create') : route('admin.deals.create'),
                'show' => Route::has('admin.deals-v2.show') ? route('admin.deals-v2.show', ['deal' => '__ID__']) : route('admin.deals.show', ['deal' => '__ID__']),
                'quote' => route('admin.quotes.create', ['deal_id' => '__ID__']),
                'taskToggle' => Route::has('admin.deals-v2.tasks.toggle') ? route('admin.deals-v2.tasks.toggle', ['task' => '__ID__']) : null,
                'whatsapp' => $whatsapp,
                'tags' => Route::has('admin.deal-tags.index') ? route('admin.deal-tags.index') : null,
                'pipelines' => Route::has('admin.pipelines-v2.index') ? route('admin.pipelines-v2.index') : (Route::has('admin.pipelines.index') ? route('admin.pipelines.index') : null),
                'pipelineEdit' => Route::has('admin.pipelines-v2.edit') ? route('admin.pipelines-v2.edit', ['pipeline' => '__ID__']) : null,
                'tableExport' => Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : null,
                'classic' => route('admin.deals.index'),
            ],
        ];

        return view('admin.deals-v2.index', [
            'config' => $config,
            'pipelines' => $pipelines,
            'pipeline' => $pipeline,
            'monthName' => self::MONTHS[now()->month - 1],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $pipelines = $this->pipelines();
        $pipeline = $this->pickPipeline($pipelines, $request->query('pipeline_id'));

        $stages = $pipeline ? PipelineStage::where('pipeline_id', $pipeline->id)->orderBy('order')->get() : collect();
        $deals = $pipeline
            ? DealRow::query()->where('deals.pipeline_id', $pipeline->id)->orderByDesc('deals.id')->get()->map(fn (Deal $d) => DealRow::make($d))->values()
            : collect();

        return response()->json([
            'today' => now()->toDateString(),
            'generated_at' => now()->format('H:i'),
            'stalled_days' => DealRow::stalledDays(),
            'pipelines' => $pipelines->map(fn (Pipeline $p) => ['id' => $p->id, 'name' => $p->name, 'is_default' => (bool) $p->is_default, 'is_active' => (bool) $p->is_active])->values(),
            'pipeline' => $pipeline ? ['id' => $pipeline->id, 'name' => $pipeline->name, 'is_default' => (bool) $pipeline->is_default] : null,
            'stages' => $stages->map(fn (PipelineStage $s) => $this->stageRow($s, $deals))->values(),
            'deals' => $deals,
            'kpis' => self::kpis($deals),
            'owners' => User::query()->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $n = trim($u->first_name . ' ' . $u->last_name), 'initials' => DealRow::initials($n)])->values(),
            'tags' => Tag::query()->orderBy('name')->get(['id', 'name', 'color'])->map(fn (Tag $t) => ['id' => $t->id, 'name' => $t->name, 'color' => $t->color])->values(),
            'goal' => $pipeline ? $this->goal($deals) : null,
        ]);
    }

    /** Panel lateral: cotizaciones ligadas (deal_quote), tareas del negocio y actividad (historial de etapas + bitácora). */
    public function summary(Request $request, int $deal): JsonResponse
    {
        $model = DealRow::query()->whereKey($deal)->firstOrFail();
        abort_unless($model->pipeline && $model->pipeline->channel === Pipeline::CHANNEL_DEALS, 404);
        $user = $request->user();
        $canQuotes = $user && $user->hasPermission('quotes', 'view');

        $quotes = $model->quotes()->orderByDesc('quotes.created_at')->get(['quotes.id', 'quotes.quote_number', 'quotes.status', 'quotes.total', 'quotes.currency', 'quotes.created_at'])
            ->map(fn ($q) => [
                'id' => $q->id, 'folio' => $q->quote_number ?: ('#' . $q->id), 'status' => $q->status,
                'status_label' => \App\Models\Quote::statusLabel((string) $q->status), 'total' => (float) $q->total,
                'currency' => $q->currency ?: 'MXN', 'created_at' => $q->created_at?->toDateString(),
                'url' => $canQuotes && Route::has('admin.quotes.show') ? route('admin.quotes.show', $q->id) : null,
            ])->values();

        $tasks = $model->tasks()->orderByRaw("status = 'closed'")->orderByRaw('due_at is null')->orderBy('due_at')->get()
            ->map(fn ($t) => ['id' => $t->id, 'title' => $t->title, 'due_at' => $t->due_at?->toDateTimeString(), 'status' => $t->status, 'done' => $t->status === 'closed'])->values();

        return response()->json([
            'deal' => DealRow::make($model),
            'quotes' => $quotes,
            'tasks' => $tasks,
            'activity' => $this->activity($model),
        ]);
    }

    // ── Indicadores (mismas reglas que deals-list.js) ───────────────────────

    /** @param Collection|array $rows filas de DealRow::make() */
    public static function kpis($rows): array
    {
        $rows = collect($rows);
        $open = $rows->where('status', 'open');
        $amt = fn ($r) => (float) ($r['amount'] ?? 0) > 0 ? (float) $r['amount'] : 0.0;
        $withAmount = $open->filter(fn ($r) => $amt($r) > 0);
        $openValue = $open->sum($amt);
        $month = now()->format('Y-m');
        $won = $rows->where('status', 'won');
        $lost = $rows->where('status', 'lost');
        $wonMonth = $won->filter(fn ($r) => $r['closed_at'] && substr($r['closed_at'], 0, 7) === $month);
        $closed = $won->count() + $lost->count();

        return [
            'open_count' => $open->count(),
            'open_without_amount' => $open->count() - $withAmount->count(),
            'open_value' => round($openValue, 2),
            'weighted' => round($open->sum(fn ($r) => (float) $r['weighted']), 2),
            'avg_ticket' => $withAmount->count() ? round($openValue / $withAmount->count(), 2) : null,
            'won_month_amount' => round($wonMonth->sum($amt), 2),
            'won_month_count' => $wonMonth->count(),
            'won_count' => $won->count(),
            'lost_count' => $lost->count(),
            'win_rate' => $closed ? (int) round($won->count() / $closed * 100) : 0,
            'stalled_count' => $open->where('stalled', true)->count(),
        ];
    }

    // ── Internos ───────────────────────────────────────────────────────────

    private function pipelines(): Collection
    {
        return Pipeline::query()->deals()->orderByDesc('is_default')->orderBy('name')->get();
    }

    private function pickPipeline(Collection $pipelines, $requested, ?Deal $deal = null): ?Pipeline
    {
        if ($requested !== null && $requested !== '' && ($p = $pipelines->firstWhere('id', (int) $requested))) {
            return $p;
        }
        if ($deal && ($p = $pipelines->firstWhere('id', $deal->pipeline_id))) {
            return $p;
        }

        return $pipelines->first(fn ($p) => $p->is_default && $p->is_active)
            ?? $pipelines->firstWhere('is_default', true)
            ?? $pipelines->firstWhere('is_active', true)
            ?? $pipelines->first();
    }

    private function stageRow(PipelineStage $s, Collection $deals): array
    {
        $mine = $deals->where('stage_id', $s->id);
        $open = $mine->where('status', 'open');
        $closedStage = $s->is_won || $s->is_lost;
        $count = $closedStage ? $mine : $open;

        return [
            'id' => $s->id, 'name' => $s->name, 'order' => (int) $s->order, 'probability' => (int) $s->probability,
            'wip_limit' => $s->wip_limit !== null ? (int) $s->wip_limit : null,
            'is_won' => (bool) $s->is_won, 'is_lost' => (bool) $s->is_lost,
            'required_fields' => array_values((array) ($s->required_fields ?? [])),
            'required_labels' => array_values(array_map(fn ($f) => self::FIELD_LABELS[$f] ?? $f, (array) ($s->required_fields ?? []))),
            'count' => $count->count(),
            'total' => round($count->sum(fn ($r) => (float) $r['amount']), 2),
            'weighted' => round($count->sum(fn ($r) => (float) $r['weighted']), 2),
        ];
    }

    /**
     * «Meta del mes» (Pronóstico): la meta de Metas (App\Models\Goal) de tipo «monto ganado» vigente hoy;
     * la de equipo (sin responsable) primero. Ganado = mismo criterio que /admin/metas (todos los negocios
     * ganados del periodo, del responsable si la meta tiene uno), con el día final completo. Esperado =
     * ponderado de los negocios abiertos de este pipeline que cierran este mes. Sin meta → null (se oculta).
     */
    private function goal(Collection $deals): ?array
    {
        $today = now()->toDateString();
        $goal = Goal::query()->where('metric_type', 'deals_won_amount')
            ->whereDate('period_start', '<=', $today)->whereDate('period_end', '>=', $today)
            ->orderByRaw('owner_id is not null')->orderByDesc('period_start')->first();
        if (! $goal || (float) $goal->target_value <= 0) {
            return null;
        }

        $won = (float) Deal::query()->where('status', 'won')
            ->whereBetween('closed_at', [$goal->period_start->copy()->startOfDay(), $goal->period_end->copy()->endOfDay()])
            ->when($goal->owner_id, fn ($q) => $q->where('owner_id', $goal->owner_id))
            ->sum('amount');
        $month = now()->format('Y-m');
        $expected = $deals->filter(fn ($r) => $r['status'] === 'open' && $r['expected_close_date'] && substr($r['expected_close_date'], 0, 7) === $month
            && (! $goal->owner_id || (int) $r['owner_id'] === (int) $goal->owner_id))->sum(fn ($r) => (float) $r['weighted']);
        $target = (float) $goal->target_value;

        return [
            'id' => $goal->id, 'name' => $goal->name, 'month' => self::MONTHS[now()->month - 1],
            'target' => $target, 'won' => round($won, 2), 'expected' => round($expected, 2),
            'percent' => (int) round($won / $target * 100),
            'owner' => $goal->owner ? trim($goal->owner->first_name . ' ' . $goal->owner->last_name) : null,
        ];
    }

    private function activity(Deal $deal): array
    {
        $items = [];
        $history = DealStageHistory::query()->with(['fromStage:id,name', 'toStage:id,name,is_won,is_lost', 'movedByUser:id,first_name,last_name'])
            ->where('deal_id', $deal->id)->orderBy('moved_at')->orderBy('id')->get();
        $lastLost = $history->filter(fn ($h) => $h->toStage?->is_lost)->last();
        foreach ($history as $h) {
            $to = $h->toStage?->name ?? 'etapa eliminada';
            if (! $h->from_stage_id) {
                $text = 'Negocio creado en «' . $to . '»';
                $tone = 'new';
            } else {
                $text = ($h->fromStage?->name ?? 'etapa eliminada') . ' → ' . $to;
                if ($h->toStage?->is_lost && $deal->lost_reason && $h->is($lastLost)) {
                    $text .= ' · motivo: ' . $deal->lost_reason;
                }
                $tone = $h->toStage?->is_won ? 'ok' : ($h->toStage?->is_lost ? 'bad' : 'move');
            }
            $items[] = ['text' => $text, 'at' => $h->moved_at?->toDateTimeString(), 'by' => $this->userName($h->movedByUser), 'tone' => $tone];
        }

        $skip = ['pipeline_stage_id', 'pipeline_id', 'status', 'closed_at', 'updated_at', 'created_at', 'deleted_by', 'folio'];
        $logs = SystemLog::query()->where('entity_type', 'deal')->where('entity_id', $deal->id)
            ->whereIn('action', ['updated', 'deleted', 'restored'])->orderBy('performed_at')->limit(200)->get();
        $users = User::query()->whereIn('id', $logs->pluck('performed_by_user_id')->filter()->unique())->get()->keyBy('id');
        foreach ($logs as $log) {
            if ($log->action === 'updated') {
                $keys = array_diff(array_keys((array) $log->new_value), $skip);
                if (! $keys) {
                    continue;
                }
                $text = 'Se editó: ' . implode(', ', array_map(fn ($k) => self::FIELD_LABELS[$k] ?? ($k === 'lost_reason' ? 'Motivo de pérdida' : $k), $keys));
            } else {
                $text = $log->description ?: ($log->action === 'deleted' ? 'Enviado a la papelera' : 'Restaurado de la papelera');
            }
            $items[] = ['text' => $text, 'at' => Carbon::parse($log->performed_at)->toDateTimeString(), 'by' => $this->userName($users->get($log->performed_by_user_id)), 'tone' => 'edit'];
        }

        usort($items, fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));

        return array_slice($items, 0, 100);
    }

    private function userName($u): string
    {
        return $u ? trim($u->first_name . ' ' . $u->last_name) : 'Sistema';
    }
}
