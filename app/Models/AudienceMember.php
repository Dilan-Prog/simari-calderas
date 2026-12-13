<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lead agregado a mano a una audiencia personalizada (Audience::TYPE_MANUAL). */
class AudienceMember extends Model
{
    public const SOURCES = [
        'inbox_entrada' => 'Inbox de entrada',
        'inbox_correo'  => 'Inbox de correo',
        'audiencias'    => 'Audiencias',
    ];

    protected $fillable = ['audience_id', 'lead_id', 'source', 'added_by'];

    public function audience(): BelongsTo
    {
        return $this->belongsTo(Audience::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
