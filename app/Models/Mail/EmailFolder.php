<?php

namespace App\Models\Mail;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Carpeta IMAP del buzón con su estado de sincronización por UID. */
class EmailFolder extends Model
{
    public const ROLES = ['inbox', 'sent', 'drafts', 'trash', 'spam', 'archive', 'custom'];

    /** Etiqueta en español y orden fijo por rol (las personalizadas van al final). */
    public const ROLE_LABELS = [
        'inbox'   => 'Bandeja de entrada',
        'drafts'  => 'Borradores',
        'sent'    => 'Enviados',
        'archive' => 'Archivo',
        'spam'    => 'Spam',
        'trash'   => 'Papelera',
    ];

    public const ROLE_ORDER = ['inbox' => 10, 'drafts' => 20, 'sent' => 30, 'archive' => 40, 'spam' => 50, 'trash' => 60, 'custom' => 100];

    protected $fillable = [
        'account_id', 'path', 'name', 'role', 'delimiter', 'uidvalidity', 'last_uid',
        'total_count', 'unread_count', 'is_selectable', 'is_subscribed', 'sort_order', 'synced_at',
    ];

    protected $casts = [
        'uidvalidity'   => 'integer',
        'last_uid'      => 'integer',
        'total_count'   => 'integer',
        'unread_count'  => 'integer',
        'is_selectable' => 'boolean',
        'is_subscribed' => 'boolean',
        'synced_at'     => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(EmailAccount::class, 'account_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class, 'folder_id');
    }

    public function displayName(): string
    {
        return self::ROLE_LABELS[$this->role] ?? $this->name;
    }
}
