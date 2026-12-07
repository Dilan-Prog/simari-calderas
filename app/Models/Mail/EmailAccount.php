<?php

namespace App\Models\Mail;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Buzón conectado por IMAP (lectura/sincronización) y SMTP (envío).
 * La contraseña se guarda cifrada (cast encrypted) y nunca se manda a la vista.
 */
class EmailAccount extends Model
{
    protected $fillable = [
        'name', 'email', 'from_name', 'username', 'password',
        'imap_host', 'imap_port', 'imap_encryption',
        'smtp_host', 'smtp_port', 'smtp_encryption',
        'signature_html', 'is_active', 'sync_enabled', 'intake_mode', 'import_days',
        'default_assignee_id', 'last_synced_at', 'last_error',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'password'       => 'encrypted',
        'is_active'      => 'boolean',
        'sync_enabled'   => 'boolean',
        'imap_port'      => 'integer',
        'smtp_port'      => 'integer',
        'import_days'    => 'integer',
        'last_synced_at' => 'datetime',
    ];

    public function folders(): HasMany
    {
        return $this->hasMany(EmailFolder::class, 'account_id')->orderBy('sort_order')->orderBy('name');
    }

    public function threads(): HasMany
    {
        return $this->hasMany(EmailThread::class, 'account_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class, 'account_id');
    }

    public function defaultAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'default_assignee_id');
    }

    public function folderByRole(string $role): ?EmailFolder
    {
        return $this->folders()->where('role', $role)->first();
    }

    /** Buzón principal (el primero activo). */
    public static function primary(): ?self
    {
        return static::where('is_active', true)->orderBy('id')->first();
    }
}
