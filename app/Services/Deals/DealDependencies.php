<?php

namespace App\Services\Deals;

use App\Models\Deal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * «Dónde se usa» de un negocio (Negocios v2 · Eliminar y Papelera). Nada bloquea: todo son avisos
 * que dicen qué le pasa a cada cosa ligada.
 *
 * - Enviar a la papelera ($purge = false): todo se conserva y sigue ligado mientras el negocio esté ahí.
 * - Eliminar definitivamente ($purge = true): las ligas a cotizaciones se quitan (pivote en cascada),
 *   el lead / WhatsApp / Google quedan sin el negocio (llave a null) y las tareas se desligan.
 *
 * for(Collection<Deal>) → [deal_id => [aviso, …]]; cada aviso:
 *   {type, count, label, effect, links: [{text, url|null}], blocks: false}
 */
class DealDependencies
{
    /** Cuántos folios / nombres se listan antes de «y N más». */
    private const SHOW = 3;

    /** Estados de una inscripción a un flujo que ya no corre. */
    private const ENROLLMENT_DONE = ['completed', 'failed', 'cancelled', 'canceled', 'exited', 'finished'];

    /** @param Collection<int, Deal> $deals */
    public function for(Collection $deals, bool $purge = false): array
    {
        $ids = $deals->pluck('id')->map(fn ($id) => (int) $id)->all();
        $out = array_fill_keys($ids, []);
        if (! $ids) {
            return [];
        }

        $quotes = $this->quotes($ids);
        $leads = $this->leads($deals);
        $tasks = $this->countBy(DB::table('tasks')->where('taskable_type', Deal::class)->whereIn('taskable_id', $ids)
            ->where('status', 'open')->when(Schema::hasColumn('tasks', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at')), 'taskable_id');
        $whatsapp = Schema::hasColumn('whatsapp_conversations', 'deal_id')
            ? $this->countBy(DB::table('whatsapp_conversations')->whereIn('deal_id', $ids), 'deal_id') : [];
        $google = Schema::hasTable('google_conversion_uploads')
            ? $this->countBy(DB::table('google_conversion_uploads')->whereIn('deal_id', $ids), 'deal_id') : [];
        $flows = Schema::hasTable('workflow_enrollments')
            ? $this->countBy(DB::table('workflow_enrollments')->where('enrollable_type', Deal::class)->whereIn('enrollable_id', $ids)
                ->whereNotIn('status', self::ENROLLMENT_DONE), 'enrollable_id') : [];

        foreach ($ids as $id) {
            if (! empty($quotes[$id])) {
                $out[$id][] = $this->quoteWarning($quotes[$id], $purge);
            }
            foreach ($leads[$id] ?? [] as $lead) {
                $out[$id][] = $this->leadWarning($lead, $purge);
            }
            if (! empty($tasks[$id])) {
                $n = $tasks[$id];
                $out[$id][] = $this->warning('tasks', $n,
                    $purge
                        ? $this->plural($n, 'tarea abierta', 'tareas abiertas') . ': ' . ($n === 1 ? 'se conserva' : 'se conservan') . ' sin negocio ligado'
                        : $this->plural($n, 'tarea abierta', 'tareas abiertas') . ' e historial de etapas: quedan guardados con el negocio en la papelera',
                    $purge
                        ? 'Las tareas siguen en Tareas; el historial de etapas del negocio se borra.'
                        : 'Siguen ligadas mientras esté en la papelera y regresan con él al restaurarlo.',
                    [['text' => 'Tareas', 'url' => Route::has('admin.tasks.index') ? route('admin.tasks.index') : null]]);
            }
            if (! empty($whatsapp[$id])) {
                $n = $whatsapp[$id];
                $out[$id][] = $this->warning('whatsapp', $n,
                    $this->plural($n, 'conversación de WhatsApp ligada', 'conversaciones de WhatsApp ligadas') . ($purge ? ': quedan sin negocio' : ': siguen apuntando a este negocio'),
                    $purge ? 'Las conversaciones se conservan en el Embudo de venta, sin negocio.' : 'No impide; se conserva como está.',
                    [['text' => 'Embudo de venta', 'url' => Route::has('admin.whatsapp-funnel.index') ? route('admin.whatsapp-funnel.index') : null]]);
            }
            if (! empty($google[$id])) {
                $n = $google[$id];
                $out[$id][] = $this->warning('google', $n,
                    $this->plural($n, 'envío de conversión a Google Ads', 'envíos de conversión a Google Ads') . ($purge ? ': se conservan sin negocio' : ': se conservan'),
                    'Lo que ya se envió a Google no se retira.',
                    [['text' => 'Conversiones de Google', 'url' => Route::has('admin.google-conversions.index') ? route('admin.google-conversions.index') : null]]);
            }
            if (! empty($flows[$id])) {
                $n = $flows[$id];
                $out[$id][] = $this->warning('workflows', $n,
                    $this->plural($n, 'flujo automático en curso', 'flujos automáticos en curso') . ' con este negocio',
                    $purge ? 'La inscripción queda apuntando a un negocio que ya no existe; revisa el flujo.' : 'La inscripción se conserva; revisa el flujo si no debe seguir.',
                    []);
            }
        }

        return $out;
    }

    // ── Internos ────────────────────────────────────────────────────────────

    /** @return array<int, Collection> deal_id → cotizaciones (id, quote_number) */
    private function quotes(array $ids): array
    {
        return DB::table('deal_quote')
            ->join('quotes', 'quotes.id', '=', 'deal_quote.quote_id')
            ->whereIn('deal_quote.deal_id', $ids)
            ->orderByDesc('quotes.id')
            ->get(['deal_quote.deal_id', 'quotes.id', 'quotes.quote_number'])
            ->groupBy('deal_id')
            ->all();
    }

    private function quoteWarning(Collection $quotes, bool $purge): array
    {
        $n = $quotes->count();
        $numbers = $quotes->pluck('quote_number')->filter()->values();
        $shown = $numbers->take(self::SHOW)->implode(', ') . ($numbers->count() > self::SHOW ? ' y ' . ($numbers->count() - self::SHOW) . ' más' : '');
        $label = $this->plural($n, 'cotización ligada', 'cotizaciones ligadas') . ($shown !== '' ? ' (' . $shown . ')' : '')
            . ($purge ? ': se quitan los enlaces' : ': ' . ($n === 1 ? 'se conserva' : 'se conservan'));

        $links = $quotes->take(self::SHOW)->map(fn ($q) => [
            'text' => (string) $q->quote_number,
            'url' => Route::has('admin.quotes.show') ? route('admin.quotes.show', $q->id) : null,
        ])->values()->all();

        return $this->warning('quotes', $n, $label,
            $purge ? 'Las cotizaciones se conservan; solo dejan de estar ligadas a este negocio.' : 'No impide; se conserva como está.',
            $links);
    }

    /**
     * Leads ligados: el del negocio (deals.lead_id) y los que lo tienen como negocio principal (leads.deal_id).
     *
     * @return array<int, array> deal_id → [{id, name, others}]
     */
    private function leads(Collection $deals): array
    {
        $ids = $deals->pluck('id')->all();
        $byDeal = [];
        foreach ($deals as $d) {
            if ($d->lead_id) {
                $byDeal[$d->id][(int) $d->lead_id] = true;
            }
        }
        foreach (DB::table('leads')->whereIn('deal_id', $ids)->get(['id', 'deal_id']) as $l) {
            $byDeal[$l->deal_id][(int) $l->id] = true;
        }
        $leadIds = collect($byDeal)->flatMap(fn ($set) => array_keys($set))->unique()->values()->all();
        if (! $leadIds) {
            return [];
        }
        $leads = DB::table('leads')->whereIn('id', $leadIds)->get(['id', 'contact_name', 'contact_company', 'contact_email', 'contact_phone'])->keyBy('id');
        // Negocios vivos de cada lead (para decir cuántos conserva).
        $dealCounts = DB::table('deals')->whereIn('lead_id', $leadIds)->whereNull('deleted_at')
            ->selectRaw('lead_id, count(*) as n, group_concat(id) as ids')->groupBy('lead_id')->get()->keyBy('lead_id');

        $out = [];
        foreach ($byDeal as $dealId => $set) {
            foreach (array_keys($set) as $leadId) {
                $l = $leads[$leadId] ?? null;
                if (! $l) {
                    continue;
                }
                $mine = $dealCounts[$leadId] ?? null;
                $liveIds = $mine ? array_map('intval', explode(',', (string) $mine->ids)) : [];
                $others = count(array_diff($liveIds, [(int) $dealId]));
                $out[$dealId][] = [
                    'id' => (int) $l->id,
                    'name' => trim((string) ($l->contact_name ?: $l->contact_company ?: $l->contact_email ?: $l->contact_phone ?: 'Lead #' . $l->id)),
                    'others' => $others,
                ];
            }
        }

        return $out;
    }

    private function leadWarning(array $lead, bool $purge): array
    {
        $keeps = $lead['others'] > 0
            ? 'Sigue con ' . $this->plural($lead['others'], 'negocio', 'negocios') . ' más.'
            : 'No tiene otros negocios.';
        $label = $purge
            ? 'El lead ' . $lead['name'] . ' deja de apuntar a este negocio'
            : 'El lead ' . $lead['name'] . ' sigue apuntando a este negocio mientras esté en la papelera';

        return $this->warning('lead', 1, $label,
            ($purge ? 'El lead se conserva sin este negocio. ' : 'El lead no cambia. ') . $keeps,
            [['text' => $lead['name'], 'url' => Route::has('admin.leads-inbox.show') ? route('admin.leads-inbox.show', $lead['id']) : null]]);
    }

    private function warning(string $type, int $count, string $label, string $effect, array $links): array
    {
        return ['type' => $type, 'count' => $count, 'label' => $label, 'effect' => $effect, 'links' => $links, 'blocks' => false];
    }

    /** @return array<int, int> */
    private function countBy($query, string $column): array
    {
        return $query->selectRaw($column . ' as k, count(*) as n')->groupBy($column)->pluck('n', 'k')
            ->mapWithKeys(fn ($n, $k) => [(int) $k => (int) $n])->all();
    }

    private function plural(int $n, string $one, string $many): string
    {
        return $n . ' ' . ($n === 1 ? $one : $many);
    }
}
