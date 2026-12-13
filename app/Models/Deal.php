<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Deal extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected static function logEntityType(): string
    {
        return 'deal';
    }

    protected $fillable = [
        'folio',
        'pipeline_id',
        'pipeline_stage_id',
        'name',
        'amount',
        'currency',
        'expected_close_date',
        'closed_at',
        'owner_id',
        'customer_id',
        'lead_id',
        'contact_id',
        'company_snapshot',
        'contact_snapshot_name',
        'contact_snapshot_email',
        'contact_snapshot_phone',
        'source',
        'status',
        'lost_reason',
        'notes',
        'deleted_by',
    ];

    protected $casts = [
        'expected_close_date' => 'date',
        'closed_at'           => 'datetime',
        'amount'               => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (Deal $deal) {
            if (empty($deal->folio)) {
                $deal->folio = self::generateFolio();
            }
        });

        // Negocios v2 (fase 0): quién mandó el negocio a la papelera; al borrarlo para siempre, sus
        // tareas se desligan (quedan sin registro relacionado en vez de apuntar a un negocio que ya no existe).
        static::deleting(function (Deal $deal) {
            if (! $deal->isForceDeleting() && auth()->user() instanceof User) {
                $deal->deleted_by = auth()->id();
                $deal->saveQuietly();
            }
        });
        static::restored(function (Deal $deal) {
            if ($deal->deleted_by !== null) {
                $deal->deleted_by = null;
                $deal->saveQuietly();
            }
        });
        static::forceDeleted(function (Deal $deal) {
            Task::where('taskable_type', Deal::class)->where('taskable_id', $deal->id)
                ->update(['taskable_type' => null, 'taskable_id' => null]);
        });

        // Fase 7: cambio de monto/moneda de una venta ya subida a Google -> RESTATEMENT.
        static::updated(function (Deal $deal) {
            if ($deal->wasChanged(['amount', 'currency'])) {
                rescue(fn () => app(\App\Services\GoogleConversionService::class)->handleAmountChange($deal), null, true);
            }
        });
    }

    public function pipeline()
    {
        return $this->belongsTo(Pipeline::class);
    }

    /** Persona de contacto del cliente (customer_contacts, columna agregada por Clientes v2). */
    public function contact()
    {
        return $this->belongsTo(CustomerContact::class, 'contact_id');
    }

    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /** Tareas abiertas, la más próxima primero (vencimiento nulo al final): «Próxima tarea» de la vista SAP. */
    public function openTasksForRow()
    {
        return $this->morphMany(Task::class, 'taskable')->where('status', 'open')
            ->orderByRaw('due_at is null')->orderBy('due_at');
    }

    /** Tareas ligadas al negocio (módulo Tareas, relación polimórfica). */
    public function tasks()
    {
        return $this->morphMany(Task::class, 'taskable');
    }

    public function stage()
    {
        return $this->belongsTo(PipelineStage::class, 'pipeline_stage_id');
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function contacts()
    {
        return $this->belongsToMany(Customer::class, 'deal_contacts')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function quotes()
    {
        return $this->belongsToMany(Quote::class, 'deal_quote')
            ->withTimestamps();
    }

    public function tags()
    {
        return $this->belongsToMany(Tag::class, 'deal_tag')
            ->withTimestamps();
    }

    public function stageHistory()
    {
        return $this->hasMany(DealStageHistory::class)->orderByDesc('moved_at');
    }

    public function scopeOpen($query)
    {
        return $query->where('status', 'open');
    }

    public function scopeStalled($query, int $days = 14)
    {
        return $query->open()->whereHas('stageHistory', function ($q) use ($days) {
            $q->whereRaw('deal_stage_history.moved_at = (select max(dsh2.moved_at) from deal_stage_history dsh2 where dsh2.deal_id = deal_stage_history.deal_id)')
              ->where('moved_at', '<', now()->subDays($days));
        });
    }

    // Auto-generate folio: NEG-YYYY-XXXX
    //
    // Hallazgo de QA (integración Fase 11-15): Deal usa SoftDeletes, así que
    // el scope global excluye por defecto los negocios eliminados de esta
    // consulta. Sin withTrashed(), max('folio') "olvida" el folio más alto
    // ya usado por un Deal borrado (soft delete) y genera el mismo folio de
    // nuevo — la UNIQUE de la columna lo rechaza con un 500 real en cuanto
    // se borra y luego se crea otro negocio dentro del mismo año. Con
    // withTrashed() la secuencia sigue avanzando sin reutilizar folios ya
    // emitidos, igual que se espera de un consecutivo tipo folio/PO.
    public static function generateFolio(): string
    {
        $year = date('Y');
        $last = static::withTrashed()->whereYear('created_at', $year)->max('folio');
        $seq  = $last ? (intval(substr($last, -4)) + 1) : 1;
        return 'NEG-' . $year . '-' . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }
}
