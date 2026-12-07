<?php

namespace App\Models\Mail;

use App\Support\UploadPath;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Adjunto de un correo. El archivo vive en UploadPath::full($path) bajo la
 * carpeta privada "mail-attachments/…" y solo se descarga con sesión y permiso
 * (nunca por URL pública /media).
 */
class EmailAttachment extends Model
{
    public const DIR = 'mail-attachments';

    protected $fillable = ['message_id', 'filename', 'mime', 'size', 'content_id', 'is_inline', 'path'];

    protected $casts = ['size' => 'integer', 'is_inline' => 'boolean'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(EmailMessage::class, 'message_id');
    }

    public function fullPath(): ?string
    {
        return $this->path ? UploadPath::full($this->path) : null;
    }
}
