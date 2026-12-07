<?php

namespace App\Models\Mail;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Conversación (hilo) de correo, ligada a lead / cliente / proveedor y clasificada. */
class EmailThread extends Model
{
    /** Clasificación principal sugerida (el campo es libre). */
    public const CATEGORIES = [
        'cliente'   => 'Cliente',
        'proveedor' => 'Proveedor',
        'lead'      => 'Prospecto',
        'interno'   => 'Interno',
        'banco'     => 'Banco / facturación',
        'notificacion' => 'Notificación',
        'spam'      => 'Spam',
        'otro'      => 'Otro',
    ];

    protected $fillable = [
        'account_id', 'subject', 'normalized_subject', 'participants', 'snippet', 'last_message_at',
        'message_count', 'unread_count', 'has_attachments', 'is_starred', 'status', 'category',
        'assigned_to', 'lead_id', 'customer_id', 'supplier_id',
    ];

    protected $casts = [
        'participants'    => 'array',
        'last_message_at' => 'datetime',
        'message_count'   => 'integer',
        'unread_count'    => 'integer',
        'has_attachments' => 'boolean',
        'is_starred'      => 'boolean',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(EmailAccount::class, 'account_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class, 'thread_id')->orderBy('sent_at')->orderBy('id');
    }

    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(EmailLabel::class, 'email_label_thread', 'thread_id', 'label_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** Quita RE:/RV:/FW:/FWD:/Re[2]: etc. para agrupar por asunto. */
    public static function normalizeSubject(?string $subject): string
    {
        $s = trim((string) $subject);
        do {
            $prev = $s;
            $s = preg_replace('/^\s*(re|rv|fw|fwd|tr|aw|wg|res|enc)(\s*\[\d+\])?\s*:\s*/iu', '', $s);
        } while ($s !== $prev);

        return mb_strtolower(mb_substr(trim($s), 0, 255));
    }

    /** Recalcula contadores, snippet, fecha y participantes a partir de sus mensajes. */
    public function refreshAggregates(): void
    {
        $msgs = $this->messages()->where('is_deleted', false)->get(['id', 'from_email', 'from_name', 'to', 'snippet', 'sent_at', 'is_read', 'has_attachments', 'direction', 'is_draft']);
        $last = $msgs->sortBy('sent_at')->last();
        $people = [];
        foreach ($msgs as $m) {
            if ($m->from_email) {
                $people[strtolower($m->from_email)] = ['email' => strtolower($m->from_email), 'name' => $m->from_name];
            }
            foreach ((array) $m->to as $r) {
                if (!empty($r['email'])) {
                    $people[strtolower($r['email'])] ??= ['email' => strtolower($r['email']), 'name' => $r['name'] ?? null];
                }
            }
        }
        $this->forceFill([
            'message_count'   => $msgs->count(),
            'unread_count'    => $msgs->where('is_read', false)->where('direction', 'in')->count(),
            'has_attachments' => $msgs->contains('has_attachments', true),
            'last_message_at' => $last?->sent_at,
            'snippet'         => $last?->snippet,
            'participants'    => array_values(array_slice($people, 0, 20)),
        ])->save();
    }
}
