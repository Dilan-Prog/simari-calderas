<?php

namespace App\Http\Controllers\Backend\FunnelV2;

use App\Models\Lead;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappMessage;
use App\Support\SapLeadsUi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Embudo de Venta v2: convierte lo que arma App\Services\Funnel\FunnelBoard (lo mismo que el Embudo clásico)
 * en etapas y tarjetas planas para funnel-board.js (Embudo-vista.dc.html). Mismas reglas que la vista clásica
 * (resources/views/admin/whatsapp-funnel/index.blade.php): monto del negocio por estado de la columna, tarea más
 * próxima, prioridad alta por tarea. Lo nuevo del diseño, con datos reales:
 *  - canal API o QR según la cuenta de la conversación;
 *  - «sin responder»: el último mensaje es del cliente (conversación) o el lead tiene reply_pending_at;
 *  - ventana de 24 h solo en la API oficial (minutos que quedan desde el último mensaje del cliente).
 *
 * Forma de cada tarjeta (estable; la lee funnel-board.js):
 *  key 'c{id}'|'l{id}', kind conv|lead, convId, leadId, stageId, name, company, phone, email, product, ch
 *  (api|qr|correo|formulario|llamada|manual|cotizacion|whatsapp), isConv, value (float|null), currency, hasDeal,
 *  dealId, dealFolio, customerId, unread, lastAt (ISO|null), preview, prevOut, unansAt (ISO|null),
 *  winMin (int|null; null = el canal no tiene ventana), task {t, due, label}|null, overdue, prio, agentId,
 *  agentName, openUrl (Ficha del lead; el modal agrega embed=1), moveUrl.
 */
class BoardPresenter
{
    /** Acentos de las columnas abiertas (los mismos del Embudo clásico y del diseño); ganada y perdida fijos. */
    public const PALETTE = ['#8b93a1', '#B45309', '#1D5FD0', '#ff6213', '#7c3aed', '#0e7490'];
    public const WON = '#0F7B3F';
    public const LOST = '#9AA1AA';

    /** @param array $board Resultado de FunnelBoard::load() */
    public static function build(array $board): array
    {
        $now = now();
        $accounts = WhatsappAccount::query()->get()->keyBy('id');
        $stages = [];
        $items = [];
        $openIdx = 0;

        foreach ($board['stages'] as $stage) {
            $won = (bool) $stage->is_won;
            $lost = (bool) $stage->is_lost;
            $stages[] = [
                'id' => $stage->id,
                'name' => $stage->name,
                'prob' => (int) ($stage->probability ?? 0),
                'won' => $won,
                'lost' => $lost,
                'accent' => $won ? self::WON : ($lost ? self::LOST : self::PALETTE[$openIdx++ % count(self::PALETTE)]),
            ];

            foreach ($board['conversationsByStage']->get($stage->id, collect()) as $c) {
                $items[] = self::conversation($c, $stage, $board, $accounts, $now);
            }
            foreach ($board['leadsByStage']->get($stage->id, collect()) as $lead) {
                $items[] = self::lead($lead, $stage, $board, $now);
            }
        }

        return ['stages' => $stages, 'items' => $items];
    }

    private static function conversation($c, $stage, array $board, Collection $accounts, Carbon $now): array
    {
        $customer = $c->customer;
        $linked = $board['linkedLeads']->get($c->id);
        $deal = self::dealFor($linked, $c->deal, $stage);
        $msgs = $c->messages;
        $last = $msgs->last();
        $lastIn = $msgs->where('sender_type', WhatsappMessage::SENDER_CONTACT)->last();
        $account = $c->account_id ? $accounts->get($c->account_id) : null;
        $qr = $account && $account->isQr();
        $win = null;
        if (! $qr) {
            $win = $lastIn && $lastIn->sent_at ? max(0, 1440 - (int) $lastIn->sent_at->diffInMinutes($now)) : 0;
        }
        $tasks = $linked ? $board['tasksByLead']->get($linked->id, collect()) : collect();
        $agent = $c->assignedUser ?? $linked?->assignee;
        $name = $customer ? trim($customer->first_name . ' ' . $customer->last_name) : '';
        $name = $name !== '' ? $name : ($linked?->contact_name ?: (string) $c->contact_phone);
        $company = $customer?->company ?: $linked?->contact_company;
        $mainDeal = $linked?->deal ?? $c->deal;

        return self::withTask([
            'key' => 'c' . $c->id,
            'kind' => 'conv',
            'convId' => $c->id,
            'leadId' => $linked?->id,
            'stageId' => $stage->id,
            'name' => $name,
            'company' => $company ?: null,
            'phone' => $c->contact_phone,
            'email' => $customer?->email ?: $linked?->contact_email,
            'product' => $deal['name'] ?: null,
            'ch' => $qr ? 'qr' : 'api',
            'isConv' => true,
            'value' => $deal['value'],
            'currency' => $deal['currency'],
            'hasDeal' => $mainDeal !== null,
            'dealId' => $mainDeal?->id,
            'dealFolio' => $mainDeal?->folio,
            'customerId' => $c->customer_id ?? $linked?->customer_id,
            'unread' => (int) $c->unread_count,
            'lastAt' => optional($c->last_message_at ?? $last?->sent_at)->toIso8601String(),
            'preview' => Str::limit(trim((string) ($last?->content ?? '')), 160),
            'prevOut' => $last !== null && $last->sender_type !== WhatsappMessage::SENDER_CONTACT,
            'unansAt' => $last && $last->sender_type === WhatsappMessage::SENDER_CONTACT ? optional($last->sent_at)->toIso8601String() : null,
            'winMin' => $win,
            'agentId' => $agent?->id,
            'agentName' => $agent ? trim($agent->first_name . ' ' . $agent->last_name) : null,
            'openUrl' => $linked ? self::leadUrl($linked) : route('admin.whatsapp-funnel.open-lead', $c->id),
            'moveUrl' => route('admin.whatsapp-funnel.move-stage', $c->id),
        ], $tasks, $now);
    }

    private static function lead(Lead $lead, $stage, array $board, Carbon $now): array
    {
        $tasks = $board['tasksByLead']->get($lead->id, collect());
        $deal = self::dealFor($lead, null, $stage);
        $agent = $lead->assignee;
        $source = (string) ($lead->source ?: 'manual');

        return self::withTask([
            'key' => 'l' . $lead->id,
            'kind' => 'lead',
            'convId' => null,
            'leadId' => $lead->id,
            'stageId' => $stage->id,
            'name' => $lead->display_name,
            'company' => $lead->contact_company ?: optional($lead->customer)->company,
            'phone' => $lead->contact_phone,
            'email' => $lead->contact_email,
            'product' => $deal['name'] ?: null,
            'ch' => $source,
            'isConv' => false,
            'value' => $deal['value'],
            'currency' => $deal['currency'],
            'hasDeal' => $lead->deal !== null,
            'dealId' => $lead->deal?->id,
            'dealFolio' => $lead->deal?->folio,
            'customerId' => $lead->customer_id,
            'unread' => 0,
            'lastAt' => optional($lead->last_activity_at ?? $lead->created_at)->toIso8601String(),
            'preview' => Str::limit((string) $lead->funnel_preview, 160),
            'prevOut' => false,
            'unansAt' => optional($lead->reply_pending_at)->toIso8601String(),
            'winMin' => null,
            'agentId' => $agent?->id,
            'agentName' => $agent ? trim($agent->first_name . ' ' . $agent->last_name) : null,
            'openUrl' => self::leadUrl($lead),
            'moveUrl' => route('admin.whatsapp-funnel.move-lead', $lead->id),
        ], $tasks, $now);
    }

    /** Tarea abierta más próxima (vencida, hoy, mañana, esta semana…) y prioridad alta, como el Embudo clásico. */
    private static function withTask(array $item, Collection $tasks, Carbon $now): array
    {
        $task = $tasks->first();
        $item['task'] = null;
        if ($task) {
            $due = 'sin_fecha';
            $label = 'Sin fecha';
            if ($task->due_at) {
                $d = $task->due_at;
                if ($d->lt($now->copy()->startOfDay())) { $due = 'vencida'; $label = 'Vencida'; }
                elseif ($d->isToday()) { $due = 'hoy'; $label = 'Hoy'; }
                elseif ($d->isTomorrow()) { $due = 'manana'; $label = 'Mañana'; }
                elseif ($d->diffInDays($now) < 7) { $due = 'semana'; $label = 'Esta semana'; }
                else { $due = 'despues'; $label = $d->format('d/m/Y'); }
            }
            $item['task'] = ['t' => (string) $task->title, 'due' => $due, 'label' => $label];
        }
        $item['overdue'] = ($item['task']['due'] ?? null) === 'vencida';
        $item['prio'] = $tasks->contains('priority', 'alta');

        return $item;
    }

    /**
     * Ficha del lead que abre el modal: la Bandeja de leads del lead. Con el Inbox v2 encendido para su bandeja
     * (correo|entrada) se abre ese; si no, la bandeja clásica, igual que el Embudo clásico.
     */
    public static function leadUrl(Lead $lead): string
    {
        $box = Lead::inboxOf($lead->source);
        if (Route::has('admin.leads-v2.inbox') && SapLeadsUi::inboxEnabled($box)) {
            return route('admin.leads-v2.inbox', ['box' => $box, 'lead' => $lead->id]);
        }

        return route('admin.leads-inbox.index', ['lead' => $lead->id, 'from' => 'embudo']);
    }

    /**
     * Monto de la tarjeta (misma regla que el Embudo clásico): suma de los negocios del lead en el mismo estado
     * que la columna (ganados en la ganada, perdidos en la perdida, abiertos en las demás); si ninguno coincide,
     * el negocio principal.
     */
    private static function dealFor($lead, $fallback, $stage): array
    {
        $dealState = fn ($d) => ($d->status === 'won' || $d->stage?->is_won) ? 'won' : (($d->status === 'lost' || $d->stage?->is_lost) ? 'lost' : 'open');
        $state = $stage->is_won ? 'won' : ($stage->is_lost ? 'lost' : 'open');
        $deals = $lead && $lead->relationLoaded('deals') && $lead->deals->isNotEmpty() ? $lead->deals : collect([$lead?->deal ?? $fallback])->filter();
        $picked = $deals->filter(fn ($d) => $dealState($d) === $state)->values();
        if ($picked->isEmpty()) {
            $picked = collect([$lead?->deal ?? $fallback])->filter()->values();
        }
        $withAmount = $picked->filter(fn ($d) => $d->amount !== null);

        return [
            'value' => $withAmount->isNotEmpty() ? (float) $withAmount->sum(fn ($d) => (float) $d->amount) : null,
            'currency' => $picked->first()?->currency ?? 'MXN',
            'name' => $picked->first()?->name,
        ];
    }

    /** Responsables del filtro y de «Asignar»: color del diseño por usuario y cuántos contactos abiertos lleva. */
    public static function agents(Collection $users, array $items, array $stages): array
    {
        $colors = [['#ffedd5', '#c2410c'], ['#e8effd', '#1d4ed8'], ['#e6f4ea', '#15803d'], ['#f1ebfd', '#6d28d9']];
        $openStage = collect($stages)->filter(fn ($s) => ! $s['won'] && ! $s['lost'])->pluck('id')->all();
        $load = collect($items)->filter(fn ($i) => in_array($i['stageId'], $openStage, true))->countBy('agentId');

        return $users->values()->map(fn (User $u, $i) => [
            'id' => $u->id,
            'name' => trim($u->first_name . ' ' . $u->last_name),
            'bg' => $colors[$u->id % 4][0],
            'fg' => $colors[$u->id % 4][1],
            'load' => (int) ($load[$u->id] ?? 0),
        ])->all();
    }
}
