<?php

namespace App\Support\TasksV2;

use App\Models\Cart;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\LeadInboundEmail;
use App\Models\Quote;
use App\Models\Task;
use App\Support\SapClientsUi;
use App\Support\SapDealsUi;
use App\Support\SapLeadsUi;
use App\Support\SapQuotesUi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Forma única de una tarea para Tareas v2 (hoja, tablero, ficha y exportar).
 * Calcula folio, origen (automatización, correo N8N o manual), registro relacionado con su liga
 * (a la vista v2 cuando su interruptor está encendido) y el estado de la fecha límite.
 */
class TaskRow
{
    /** Tipos de registro relacionado que se pueden elegir en Tareas v2: clave => [clase, etiqueta]. */
    public const RELATED = [
        'lead'       => [Lead::class, 'Lead'],
        'cliente'    => [Customer::class, 'Cliente'],
        'negocio'    => [Deal::class, 'Negocio'],
        'cotizacion' => [Quote::class, 'Cotización'],
    ];

    public const WITH = ['assignee', 'createdByWorkflow', 'deletedBy'];

    /** Consulta base con las relaciones que necesita make(). */
    public static function query(bool $withTrashed = false): Builder
    {
        $q = Task::query()->with(array_merge(self::WITH, [
            'taskable' => fn (MorphTo $m) => $m->morphWith([Quote::class => ['customer'], Deal::class => ['stage']]),
        ]))->withCount('notes');

        return $withTrashed ? $q->withTrashed() : $q;
    }

    /** Ids (de la colección dada) creados por el flujo de correos entrantes N8N. */
    public static function emailTaskIds(Collection $tasks): array
    {
        if ($tasks->isEmpty()) {
            return [];
        }

        return LeadInboundEmail::whereIn('task_id', $tasks->pluck('id'))->pluck('task_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Clave del tipo de registro relacionado (lead, cliente, negocio, cotizacion, carrito) o null. */
    public static function relatedKey(?string $type): ?string
    {
        foreach (self::RELATED as $key => [$class]) {
            if ($type === $class) {
                return $key;
            }
        }

        return $type === Cart::class ? 'carrito' : null;
    }

    /** Nombre visible de un cliente (empresa o nombre). */
    public static function customerName($c): string
    {
        if (! $c) {
            return '';
        }

        return trim((string) ($c->company ?: trim($c->first_name . ' ' . $c->last_name)));
    }

    /**
     * Registro relacionado: ['key','kind','id','label','sub','url'].
     * Sin registro ligado cae a related_reference (texto libre del clásico).
     */
    public static function related(Task $t): array
    {
        $key = self::relatedKey($t->taskable_type);
        $m = $t->taskable;
        if (! $key || ! $m) {
            $ref = trim((string) $t->related_reference);

            return ['key' => $key, 'kind' => $key ? (self::RELATED[$key][1] ?? 'Carrito') : null, 'id' => $t->taskable_id,
                'label' => $ref !== '' ? $ref : null, 'sub' => $key ? 'Registro borrado' : null, 'url' => null];
        }

        [$label, $sub, $url] = match ($key) {
            'lead' => [$m->display_name, $m->contact_company ?: null,
                SapLeadsUi::enabled() ? route('admin.leads-v2.show', $m->id) : route('admin.leads-inbox.show', $m->id)],
            'cliente' => [self::customerName($m), $m->company ? trim($m->first_name . ' ' . $m->last_name) : null,
                SapClientsUi::enabled() ? route('admin.clients-v2.show', $m->id) : route('admin.clients.information', $m->id)],
            'negocio' => [trim(($m->folio ? $m->folio . ' · ' : '') . $m->name), $m->stage?->name,
                SapDealsUi::enabled() ? route('admin.deals-v2.show', $m->id) : route('admin.deals.show', $m->id)],
            'cotizacion' => [trim($m->quote_number . (($n = self::customerName($m->customer) ?: (string) $m->guest_company) !== '' ? ' · ' . $n : '')),
                Quote::statusLabel((string) $m->status),
                SapQuotesUi::enabled() ? route('admin.quotes-v2.show', $m->id) : route('admin.quotes.show', $m->id)],
            default => ['Carrito #' . $m->id, null, null],
        };

        return ['key' => $key, 'kind' => self::RELATED[$key][1] ?? 'Carrito', 'id' => $m->id, 'label' => $label, 'sub' => $sub, 'url' => $url];
    }

    /** Estado de la fecha límite: closed | none | overdue | today | week (próximos 7 días) | later. */
    public static function dueState(Task $t, ?Carbon $now = null): string
    {
        $now = $now ?? now();
        if ($t->status === 'closed') {
            return 'closed';
        }
        if (! $t->due_at) {
            return 'none';
        }
        if ($t->due_at->lt($now)) {
            return 'overdue';
        }
        if ($t->due_at->isSameDay($now)) {
            return 'today';
        }

        return $t->due_at->lte($now->copy()->addDays(7)) ? 'week' : 'later';
    }

    /** Origen: ['key' => auto|correo|manual, 'label' => …, 'workflow_id' => ?int]. */
    public static function origin(Task $t, array $emailTaskIds = []): array
    {
        if ($t->created_by_workflow_id) {
            return ['key' => 'auto', 'label' => 'Automatización · ' . ($t->createdByWorkflow?->name ?? '#' . $t->created_by_workflow_id), 'workflow_id' => (int) $t->created_by_workflow_id];
        }
        if (in_array((int) $t->id, $emailTaskIds, true)) {
            return ['key' => 'correo', 'label' => 'Correo N8N', 'workflow_id' => null];
        }

        return ['key' => 'manual', 'label' => 'Manual', 'workflow_id' => null];
    }

    /** Fila uniforme. $emailTaskIds viene de emailTaskIds() sobre el mismo lote. */
    public static function make(Task $t, array $emailTaskIds = []): array
    {
        return [
            'id'                => $t->id,
            'folio'             => $t->folio,
            'title'             => $t->title,
            'description'       => $t->description,
            'status'            => $t->status,
            'status_label'      => Task::statusLabel((string) $t->status),
            'priority'          => $t->priority,
            'priority_label'    => $t->priority ? (Task::PRIORITIES[$t->priority] ?? $t->priority) : null,
            'type'              => $t->type,
            'type_label'        => $t->type ? (Task::TYPES[$t->type] ?? $t->type) : null,
            'assigned_to'       => $t->assigned_to,
            'owner'             => $t->assignee?->full_name,
            'due_at'            => $t->due_at?->format('Y-m-d H:i'),
            'due_label'         => $t->due_at ? \App\Support\SapDate::dt($t->due_at) : null,
            'due_state'         => self::dueState($t),
            'remind_offset'     => $t->remind_offset,
            'remind_via'        => $t->remind_via,
            'related'           => self::related($t),
            'related_reference' => $t->related_reference,
            'origin'            => self::origin($t, $emailTaskIds),
            'notes_count'       => (int) ($t->notes_count ?? 0),
            'created_at'        => $t->created_at?->format('Y-m-d H:i'),
            'created_label'     => $t->created_at ? \App\Support\SapDate::dt($t->created_at) : null,
            'closed_at'         => $t->closed_at?->format('Y-m-d H:i'),
            'deleted'           => $t->trashed(),
            'deleted_by'        => $t->deletedBy?->full_name,
            'urls'              => [
                'show' => route('admin.tasks-v2.show', $t->id),
                'edit' => route('admin.tasks-v2.edit', $t->id),
            ],
        ];
    }
}
