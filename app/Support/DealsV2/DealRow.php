<?php

namespace App\Support\DealsV2;

use App\Models\Deal;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Forma única de un negocio para la vista SAP (Vista general, Lista ALV, panel lateral, ficha, F4 y exportar).
 * Así todas las pantallas calculan igual el ponderado, los días en etapa, «estancado» y la próxima tarea.
 *
 * Uso: DealRow::query() (con relaciones y la fecha de entrada a la etapa) y DealRow::make($deal).
 */
class DealRow
{
    /** Relaciones que DealRow::make() necesita (evita N+1). */
    public const WITH = ['pipeline:id,name,channel', 'stage', 'owner:id,first_name,last_name', 'customer:id,first_name,last_name,company,email,phone',
        'contact:id,customer_id,name,email,phone,position', 'tags:id,name,color', 'openTasksForRow'];

    public static function stalledDays(): int
    {
        $v = (int) Setting::get('deals.stalled_days', config('deals.stalled_days', 14));

        return $v > 0 ? $v : 14;
    }

    /**
     * Consulta base: relaciones, cuántas cotizaciones tiene y `stage_entered_at` (último movimiento
     * registrado en deal_stage_history; si no hay, la fecha de alta).
     */
    public static function query(bool $withTrashed = false): Builder
    {
        $q = Deal::query()
            ->with(self::WITH)
            ->withCount('quotes')
            ->addSelect(['stage_entered_at' => \App\Models\DealStageHistory::query()
                ->selectRaw('max(moved_at)')
                ->whereColumn('deal_stage_history.deal_id', 'deals.id')]);

        return $withTrashed ? $q->withTrashed() : $q;
    }

    public static function daysInStage(Deal $deal): int
    {
        $entered = $deal->getAttribute('stage_entered_at') ?: $deal->created_at;

        return $entered ? (int) Carbon::parse($entered)->startOfDay()->diffInDays(now()->startOfDay()) : 0;
    }

    public static function customerName(Deal $deal): string
    {
        if ($deal->customer) {
            $c = $deal->customer;

            return trim((string) ($c->company ?: trim($c->first_name . ' ' . $c->last_name)));
        }

        return (string) ($deal->company_snapshot ?: $deal->contact_snapshot_name ?: '');
    }

    public static function initials(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
        $out = '';
        foreach (array_slice(array_filter($parts), 0, 2) as $p) {
            $out .= mb_strtoupper(mb_substr($p, 0, 1));
        }

        return $out;
    }

    public static function make(Deal $deal): array
    {
        $stage = $deal->stage;
        $prob = (int) ($stage?->probability ?? 0);
        $amount = $deal->amount !== null ? (float) $deal->amount : null;
        $closed = in_array($deal->status, ['won', 'lost'], true);
        $weighted = $amount === null ? 0.0 : ($deal->status === 'won' ? $amount : ($deal->status === 'lost' ? 0.0 : round($amount * $prob / 100, 2)));
        $days = self::daysInStage($deal);
        $ownerName = $deal->owner ? trim($deal->owner->first_name . ' ' . $deal->owner->last_name) : null;
        $task = $deal->relationLoaded('openTasksForRow') ? $deal->openTasksForRow->first() : null;
        $contactName = $deal->contact?->name ?: $deal->contact_snapshot_name;

        return [
            'id' => $deal->id,
            'folio' => $deal->folio,
            'name' => $deal->name,
            'pipeline_id' => $deal->pipeline_id,
            'pipeline' => $deal->pipeline?->name,
            'stage_id' => $deal->pipeline_stage_id,
            'stage' => $stage?->name,
            'probability' => $prob,
            'stage_kind' => $stage?->is_won ? 'won' : ($stage?->is_lost ? 'lost' : 'open'),
            'amount' => $amount,
            'currency' => $deal->currency ?: 'MXN',
            'weighted' => $weighted,
            'status' => $deal->status ?: 'open',
            'status_label' => ['open' => 'Abierto', 'won' => 'Ganado', 'lost' => 'Perdido'][$deal->status ?: 'open'] ?? $deal->status,
            'lost_reason' => $deal->lost_reason,
            'owner_id' => $deal->owner_id,
            'owner' => $ownerName,
            'owner_initials' => self::initials($ownerName),
            'customer_id' => $deal->customer_id,
            'customer' => self::customerName($deal),
            'contact_id' => $deal->contact_id,
            'contact' => $contactName,
            'contact_email' => $deal->contact?->email ?: $deal->contact_snapshot_email ?: $deal->customer?->email,
            'contact_phone' => $deal->contact?->phone ?: $deal->contact_snapshot_phone ?: $deal->customer?->phone,
            'source' => $deal->source,
            'notes' => $deal->notes,
            'expected_close_date' => $deal->expected_close_date?->toDateString(),
            'closed_at' => $deal->closed_at?->toDateTimeString(),
            'created_at' => $deal->created_at?->toDateTimeString(),
            'days_in_stage' => $closed ? null : $days,
            'stalled' => ! $closed && $days >= self::stalledDays(),
            'next_task' => $task ? ['id' => $task->id, 'title' => $task->title, 'due_at' => $task->due_at?->toDateTimeString(), 'priority' => $task->priority] : null,
            'tags' => $deal->tags->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'color' => $t->color])->values()->all(),
            'quotes_count' => (int) ($deal->quotes_count ?? 0),
            'lead_id' => $deal->lead_id,
            'deleted_at' => $deal->deleted_at?->toDateTimeString(),
            'urls' => [
                'show' => \Illuminate\Support\Facades\Route::has('admin.deals-v2.show') ? route('admin.deals-v2.show', $deal->id) : route('admin.deals.show', $deal->id),
                'edit' => \Illuminate\Support\Facades\Route::has('admin.deals-v2.edit') ? route('admin.deals-v2.edit', $deal->id) : route('admin.deals.edit', $deal->id),
                'quote' => route('admin.quotes.create', ['deal_id' => $deal->id]),
            ],
        ];
    }
}
