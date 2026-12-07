<?php

namespace App\Models\Mail;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un correo (entrada o salida) sincronizado del buzón o enviado desde el sistema. */
class EmailMessage extends Model
{
    protected $fillable = [
        'account_id', 'folder_id', 'thread_id', 'uid', 'message_id', 'message_id_hash', 'in_reply_to', 'references',
        'from_email', 'from_name', 'to', 'cc', 'bcc', 'reply_to', 'subject', 'text_body', 'html_body', 'snippet',
        'sent_at', 'direction', 'is_read', 'is_starred', 'is_answered', 'is_draft', 'is_deleted', 'has_attachments',
        'size', 'is_bounce', 'bounce_recipient', 'bounce_status', 'send_status', 'send_error', 'sent_by_user_id',
    ];

    protected $casts = [
        'to'              => 'array',
        'cc'              => 'array',
        'bcc'             => 'array',
        'reply_to'        => 'array',
        'sent_at'         => 'datetime',
        'uid'             => 'integer',
        'size'            => 'integer',
        'is_read'         => 'boolean',
        'is_starred'      => 'boolean',
        'is_answered'     => 'boolean',
        'is_draft'        => 'boolean',
        'is_deleted'      => 'boolean',
        'has_attachments' => 'boolean',
        'is_bounce'       => 'boolean',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(EmailAccount::class, 'account_id');
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(EmailFolder::class, 'folder_id');
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(EmailThread::class, 'thread_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(EmailAttachment::class, 'message_id');
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_user_id');
    }

    /** Normaliza un Message-ID (sin <> ni espacios) y su hash para búsquedas. */
    public static function cleanMessageId(?string $id): ?string
    {
        $id = trim((string) $id);
        $id = trim($id, " \t\r\n<>");

        return $id === '' ? null : $id;
    }

    public static function hashMessageId(?string $id): ?string
    {
        $id = static::cleanMessageId($id);

        return $id === null ? null : sha1(strtolower($id));
    }

    /** Asigna message_id + hash en un solo paso. */
    public function setMessageIdValue(?string $id): void
    {
        $this->message_id = static::cleanMessageId($id);
        $this->message_id_hash = static::hashMessageId($id);
    }
}
