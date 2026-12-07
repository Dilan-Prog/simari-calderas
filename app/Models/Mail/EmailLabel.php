<?php

namespace App\Models\Mail;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Etiqueta para clasificar conversaciones. */
class EmailLabel extends Model
{
    protected $fillable = ['name', 'color', 'sort_order'];

    public function threads(): BelongsToMany
    {
        return $this->belongsToMany(EmailThread::class, 'email_label_thread', 'label_id', 'thread_id');
    }
}
