<?php

namespace App\Services;

use App\Models\Deal;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\Task;
use App\Models\User;
use App\Support\LeadStages;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «Dar seguimiento» a una cotización (desde Cotizaciones o desde la ficha del lead).
 *
 * Deja la cotización en la Bandeja de leads para no perderla:
 *  1. Lead: el abierto del cliente / correo / teléfono, o uno nuevo con origen «Cotización».
 *  2. Negocio: el que ya tenga la cotización ligada o uno nuevo con ella (solo si hay cliente dado de alta;
 *     una cotización a invitado sin cliente queda solo en el lead hasta que lo agreguen como cliente).
 *  3. Etapa del lead: avanza a la de «Cotizado» del Embudo de Venta (nunca retrocede).
 *  4. Tarea «Dar seguimiento a la cotización» a FOLLOW_UP_DAYS días.
 * Si ya tiene seguimiento, reutiliza lead y negocio y solo programa el siguiente recordatorio cuando el
 * suyo venció o ya se cerró (con uno vigente no cambia nada).
 */
class QuoteFollowUpService
{
    public const FOLLOW_UP_DAYS = 3;

    /** Título de su tarea: con el folio, la columna Seguimiento sabe de qué cotización es. */
    public const TASK_TITLE = 'Dar seguimiento a la cotización ';

    /** @return array{lead: Lead, deal: ?Deal, task: ?Task, created: bool} */
    public function followUp(Quote $quote, ?User $user = null): array
    {
        if ($quote->lead_id && ($existing = Lead::find($quote->lead_id))) {
            return ['lead' => $existing, 'deal' => $this->dealOf($quote), 'task' => $this->renewTask($quote, $existing, $user), 'created' => false];
        }

        return DB::transaction(function () use ($quote, $user) {
            $quote->loadMissing(['customer', 'createdBy']);
            $customer = $quote->customer;
            $leads = app(LeadService::class);

            $email = $customer?->email ?: $quote->guest_email;
            $phone = $customer?->phone ?: $quote->guest_phone;
            $name = $customer ? trim($customer->first_name . ' ' . $customer->last_name) : $quote->guest_name;

            $lead = $leads->capture([
                'source'            => 'cotizacion',
                'customer_id'       => $customer?->id,
                'name'              => $name,
                'email'             => $email,
                'phone'             => $phone,
                'skip_arrival_task' => true,
            ]);

            $ownerId = $quote->created_by_user_id ?: $user?->id;
            $company = $customer?->company ?: $quote->guest_company;
            $dirty = false;
            if (blank($lead->contact_company) && filled($company)) {
                $lead->contact_company = mb_substr($company, 0, 150);
                $dirty = true;
            }
            if (! $lead->assigned_to && $ownerId) {
                $lead->assigned_to = $ownerId;
                $dirty = true;
            }
            if ($dirty) {
                $lead->save();
            }

            $deal = $this->ensureDeal($quote, $lead, $ownerId, $user);
            $this->advanceStage($lead->fresh());

            $task = $this->createTask($quote, $lead, $ownerId);

            $quote->forceFill(['lead_id' => $lead->id])->saveQuietly();
            $lead->forceFill(['last_activity_at' => now()])->save();

            return ['lead' => $lead->fresh(), 'deal' => $deal, 'task' => $task, 'created' => true];
        });
    }

    /** Siguiente recordatorio de una cotización ya en seguimiento; null si el suyo sigue vigente o ya no hay nada que cerrar. */
    private function renewTask(Quote $quote, Lead $lead, ?User $user): ?Task
    {
        if (in_array($quote->status, ['accepted', 'rejected'], true)) {
            return null;
        }
        $open = Task::where('taskable_type', Lead::class)->where('taskable_id', $lead->id)->where('status', 'open')
            ->where('title', self::TASK_TITLE . $quote->quote_number)->orderBy('id')->get();
        if ($open->isEmpty()) {
            return $this->createTask($quote, $lead, $quote->created_by_user_id ?: $user?->id);
        }
        $late = $open->filter(fn (Task $t) => ! $t->due_at || ($t->due_at->isPast() && ! $t->due_at->isToday()));
        $late->each(fn (Task $t) => $t->update(['due_at' => $this->nextDue(), 'reminded_at' => null]));

        return $late->first();
    }

    private function nextDue(): \Carbon\Carbon
    {
        return now()->addDays(self::FOLLOW_UP_DAYS)->setTime(10, 0);
    }

    private function createTask(Quote $quote, Lead $lead, ?int $ownerId): Task
    {
        return Task::create([
            'taskable_type' => Lead::class,
            'taskable_id'   => $lead->id,
            'assigned_to'   => $lead->assigned_to ?: $ownerId,
            'title'         => self::TASK_TITLE . $quote->quote_number,
            'description'   => 'Cotización ' . $quote->quote_number . ' por ' . ($quote->currency ?: 'MXN') . ' $' . number_format((float) $quote->total, 2)
                . ' (' . Quote::statusLabel((string) $quote->status) . ')'
                . ($quote->valid_until ? ', válida hasta ' . $quote->valid_until->format('d/m/Y') : '')
                . '. Contacta al cliente para cerrarla.',
            'priority'      => 'media',
            'due_at'        => $this->nextDue(),
            'status'        => 'open',
        ]);
    }

    /** Cotizaciones del contacto del lead: de su cliente, ya mandadas a este lead, o a invitado con su correo/teléfono. */
    public function quotesForLead(Lead $lead, int $limit = 30): Collection
    {
        $email = LeadService::normalizeEmail($lead->contact_email);
        $last10 = collect([$lead->phone_normalized, $lead->whatsapp_normalized])
            ->map(fn ($p) => substr(preg_replace('/\D+/', '', (string) $p), -10))
            ->filter(fn ($p) => strlen($p) === 10)->unique()->values();

        if (! $lead->customer_id && ! $email && $last10->isEmpty()) {
            return Quote::with('deals:id,folio')->where('lead_id', $lead->id)->latest('id')->limit($limit)->get();
        }

        return Quote::query()
            ->with('deals:id,folio')
            ->where(function ($q) use ($lead, $email, $last10) {
                $q->where('lead_id', $lead->id);
                if ($lead->customer_id) {
                    $q->orWhere('customer_id', $lead->customer_id);
                }
                if ($email) {
                    $q->orWhereRaw('LOWER(guest_email) = ?', [$email]);
                }
                foreach ($last10 as $digits) {
                    $q->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(guest_phone,' ',''),'-',''),'(',''),')',''),'+','') LIKE ?", ['%' . $digits]);
                }
            })
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    private function dealOf(Quote $quote): ?Deal
    {
        return $quote->deals()->orderByDesc('deal_quote.id')->first();
    }

    private function ensureDeal(Quote $quote, Lead $lead, ?int $ownerId, ?User $user): ?Deal
    {
        if ($deal = $this->dealOf($quote)) {
            if (! $deal->lead_id) {
                $deal->forceFill(['lead_id' => $lead->id])->save();
            }
            if (! $lead->deal_id) {
                $lead->forceFill(['deal_id' => $deal->id])->save();
            }

            return $deal;
        }

        if (! $lead->customer_id) {
            return null; // invitado sin cliente: el negocio se crea al agregarlo como cliente
        }

        $dealService = app(LeadDealService::class);
        $deal = $dealService->createForLead($lead, [
            'name'     => 'Cotización ' . $quote->quote_number,
            'amount'   => $quote->total,
            'currency' => $quote->currency ?: 'MXN',
            'owner_id' => $ownerId,
            'expected_close_date' => $quote->valid_until?->toDateString(),
        ], $user);
        $dealService->attachQuote($deal, $quote);

        return $deal;
    }

    /** Mueve el lead a la etapa de «Cotizado» del Embudo de Venta si todavía está antes. */
    private function advanceStage(Lead $lead): void
    {
        try {
            $stages = LeadStages::stages($lead);
            $open = $stages->where('is_won', false)->where('is_lost', false)->values();
            $target = $open->first(fn ($s) => str_contains(mb_strtolower($s->name), 'cotiz'));
            if (! $target) {
                return;
            }
            $current = LeadStages::current($lead, $stages);
            $curIdx = $current ? $open->search(fn ($s) => $s->id === $current->id) : -1;
            if ($current && ($current->is_won || $current->is_lost)) {
                return;
            }
            if ($curIdx === false || $curIdx < $open->search(fn ($s) => $s->id === $target->id)) {
                LeadStages::move($lead, $target);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
