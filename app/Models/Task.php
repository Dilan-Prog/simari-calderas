<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Task extends Model
{
    use HasFactory;
    use SoftDeletes;
    use \App\Traits\LogsActivity;

    /**
     * Mismo criterio que Quote::statusLabel()/SalesOrder::statusLabel() --
     * slug en inglés guardado en BD (compatible con 'open' que ya usan
     * scopeOpen()/el default de la API), etiqueta en español para la UI.
     */
    const STATUSES = [
        'open'        => 'Abierto',
        'pending'     => 'Pendiente',
        'in_progress' => 'En Proceso',
        'in_review'   => 'En Revisión',
        'closed'      => 'Cerrada',
    ];

    const TYPES = [
        'llamada'  => 'Llamada',
        'whatsapp' => 'WhatsApp',
        'correo'   => 'Correo',
        'visita'   => 'Visita',
        'cobranza' => 'Cobranza',
    ];

    const PRIORITIES = [
        'baja'  => 'Baja',
        'media' => 'Media',
        'alta'  => 'Alta',
    ];

    public static function statusLabel(string $status): string
    {
        return self::STATUSES[$status] ?? $status;
    }

    protected $fillable = [
        'taskable_type',
        'taskable_id',
        'assigned_to',
        'title',
        'description',
        'due_at',
        'status',
        'closed_at',
        'created_by_workflow_id',
        'deleted_by',
        'type',
        'priority',
        'related_reference',
        'remind_offset',
        'remind_via',
        'reminded_at',
        'auto_close_on',
        'auto_closed_at',
    ];

    protected $casts = [
        'due_at'      => 'datetime',
        'closed_at'   => 'datetime',
        'reminded_at' => 'datetime',
        'auto_closed_at' => 'datetime',
    ];

    /** Recordatorio antes de la fecha límite (Tareas v2): clave => [etiqueta, minutos]. */
    const REMINDERS = [
        '15m' => ['15 minutos antes', 15],
        '1h'  => ['1 hora antes', 60],
        '1d'  => ['1 día antes', 1440],
    ];

    /**
     * Por dónde se avisa el recordatorio. La campana del panel siempre se usa; «correo» además envía un
     * correo al responsable. WhatsApp no aplica: solo se envía a clientes desde sus conversaciones.
     */
    const REMIND_VIA = [
        'panel' => 'Notificación en el panel',
        'correo' => 'Correo',
    ];

    /** Folio visible de la tarea (TAR-0418). */
    public function getFolioAttribute(): string
    {
        return 'TAR-' . str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    /** Momento en que toca avisar el recordatorio, o null si no tiene. */
    public function remindAt(): ?\Illuminate\Support\Carbon
    {
        $min = self::REMINDERS[$this->remind_offset][1] ?? null;

        return ($min && $this->due_at) ? $this->due_at->copy()->subMinutes($min) : null;
    }

    public function taskable(): MorphTo
    {
        return $this->morphTo();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * Quién la eliminó -- "eliminar" aquí siempre es borrado lógico
     * (SoftDeletes), la fila se queda visible como "Eliminada por {nombre}".
     */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function notes(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TaskNote::class)->latest();
    }

    public function events(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TaskEvent::class);
    }

    /**
     * Tareas creadas sin sesión (n8n/API, workflows, captura de correo) no pasan por un controlador que
     * registre el evento 'created', así que avisan desde aquí. Las del panel avisan vía logEvent().
     */
    protected static function booted(): void
    {
        // Si cambia la fecha límite o el recordatorio, el aviso se vuelve a programar.
        static::saving(function (Task $task) {
            if ($task->exists && ($task->isDirty('due_at') || $task->isDirty('remind_offset')) && ! $task->isDirty('reminded_at')) {
                $task->reminded_at = null;
            }
        });

        static::created(function (Task $task) {
            if (! auth()->check()) {
                app(\App\Services\NotificationService::class)->notifyTask($task, 'Tarea nueva', $task->title, null, 'created');
            }
        });
    }

    /** Tipos de movimiento que NO generan notificación (correos enviados los hace el sistema y ya son visibles en el lead). */
    private const SILENT_EVENTS = ['sent_email'];

    /**
     * Registra un movimiento en el historial de la tarea (user null = sistema) y lo notifica a quien
     * corresponda (responsable, creador, permiso notif-tarea y copias; nunca al propio actor).
     */
    public function logEvent(string $type, string $title, ?int $userId = null, ?int $outboundEmailId = null): TaskEvent
    {
        $event = $this->events()->create(['type' => $type, 'title' => $title, 'user_id' => $userId, 'outbound_email_id' => $outboundEmailId]);

        if (! in_array($type, self::SILENT_EVENTS, true)) {
            $actor = $userId ? User::find($userId) : null;
            app(\App\Services\NotificationService::class)->notifyTask(
                $this,
                $this->title,
                ($actor ? $actor->full_name . ': ' : '') . $title,
                $actor,
                'event:' . $event->id
            );
        }

        return $event;
    }

    public function createdByWorkflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class, 'created_by_workflow_id');
    }

    public function scopeOpen($query)
    {
        return $query->where('status', 'open');
    }

    /**
     * Etiqueta legible del registro relacionado (taskable), para listar
     * tareas sin que la vista tenga que conocer cada tipo de modelo posible.
     */
    public function taskableLabel(): ?string
    {
        if (!$this->taskable) {
            return null;
        }

        return match ($this->taskable_type) {
            \App\Models\Quote::class => 'Cotización ' . $this->taskable->quote_number,
            \App\Models\Deal::class  => 'Negocio ' . $this->taskable->name,
            \App\Models\Cart::class  => 'Carrito #' . $this->taskable->id,
            \App\Models\Lead::class  => 'Lead ' . $this->taskable->display_name,
            \App\Models\Customer::class => 'Cliente ' . trim($this->taskable->first_name . ' ' . $this->taskable->last_name) . ($this->taskable->company ? ' · ' . $this->taskable->company : ''),
            default                  => class_basename($this->taskable_type) . ' #' . $this->taskable->getKey(),
        };
    }

    /**
     * URL al registro relacionado en el admin, si existe una ruta conocida
     * para ese tipo -- null si no hay a dónde enlazar (o si el registro
     * relacionado fue borrado).
     */
    public function taskableUrl(): ?string
    {
        if (!$this->taskable) {
            return null;
        }

        return match ($this->taskable_type) {
            \App\Models\Quote::class => route('admin.quotes.show', $this->taskable_id),
            \App\Models\Deal::class  => route('admin.deals.show', $this->taskable_id),
            \App\Models\Lead::class  => route('admin.leads-inbox.show', $this->taskable_id),
            \App\Models\Customer::class => route('admin.clients.information', $this->taskable_id),
            default                  => null,
        };
    }

    /**
     * Datos del cliente de la cotización relacionada, para mostrar "de qué
     * cliente se trata" directo en el detalle de la tarea sin tener que
     * entrar a la cotización -- cae a los datos de invitado (guest_*) si la
     * cotización no tiene un Customer de cuenta ligado.
     */
    public function taskableCustomerInfo(): ?array
    {
        // Tarea ligada directamente a un cliente (avisos del portal): sus propios datos.
        if ($this->taskable instanceof \App\Models\Customer) {
            $c = $this->taskable;

            return [
                'name'    => trim($c->first_name . ' ' . $c->last_name),
                'phone'   => $c->phone,
                'email'   => $c->email,
                'company' => $c->company,
                'rfc'     => $c->rfc,
            ];
        }

        if (!$this->taskable instanceof \App\Models\Quote) {
            return null;
        }

        $quote = $this->taskable;
        $customer = $quote->customer;

        return [
            'name'    => $customer ? trim($customer->first_name . ' ' . $customer->last_name) : $quote->guest_name,
            'phone'   => $customer?->phone ?? $quote->guest_phone,
            'email'   => $customer?->email ?? $quote->guest_email,
            'company' => $customer?->company ?? $quote->guest_company,
            'rfc'     => $customer?->rfc ?? $quote->guest_rfc,
        ];
    }

    /**
     * Resumen para el botón "Vista rápida" del detalle de la tarea -- evita
     * tener que salir a /admin/cotizaciones/{id} solo para ver el estatus o
     * el total.
     */
    public function taskableQuickView(): ?array
    {
        if (!$this->taskable instanceof \App\Models\Quote) {
            return null;
        }

        $quote = $this->taskable;

        return [
            'quote_number' => $quote->quote_number,
            'status_label' => \App\Models\Quote::statusLabel($quote->status),
            'total'        => number_format((float) $quote->total, 2) . ' ' . $quote->currency,
            'valid_until'  => optional($quote->valid_until)->format('d/m/Y'),
            'sent_at'      => optional($quote->sent_at)->format('d/m/Y H:i'),
        ];
    }

    /**
     * Productos cotizados, para el botón "Vista rápida" -- product_name/
     * product_sku vienen ya congelados en el propio QuoteItem (snapshot al
     * momento de cotizar, no cambian si el producto se edita después); la
     * imagen sí se lee del Product real porque el item no guarda una propia.
     */
    public function taskableQuoteItems(): ?array
    {
        if (!$this->taskable instanceof \App\Models\Quote) {
            return null;
        }

        return $this->taskable->items->map(fn ($item) => [
            'name'      => $item->product_name,
            'sku'       => $item->product_sku,
            'image_url' => $item->product?->cover_image_url,
        ])->values()->all();
    }
}
