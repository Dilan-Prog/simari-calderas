<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audiencia personalizada: segmento dinámico de leads y/o clientes definido por reglas
 * (ver App\Services\AudienceBuilder). Los miembros no se guardan: se calculan al vuelo.
 *
 * rules: [{"field":"tags","op":"any","value":[1,2]}, {"field":"lead.source","op":"in","value":["whatsapp"]}, ...]
 */
class Audience extends Model
{
    public const ENTITIES = [
        'leads'     => 'Leads',
        'customers' => 'Clientes',
        'both'      => 'Leads y clientes',
    ];

    public const MATCHES = [
        'all' => 'Cumplir todas las reglas',
        'any' => 'Cumplir cualquiera de las reglas',
    ];

    protected $fillable = [
        'name', 'description', 'entity', 'match', 'rules',
        'created_by', 'last_count', 'last_computed_at', 'email_list_id',
    ];

    protected $casts = [
        'rules'            => 'array',
        'last_count'       => 'integer',
        'last_computed_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function emailList(): BelongsTo
    {
        return $this->belongsTo(EmailList::class);
    }

    public function getEntityLabelAttribute(): string
    {
        return self::ENTITIES[$this->entity] ?? $this->entity;
    }

    /** Definición que consume AudienceBuilder (también sirve para la vista previa sin guardar). */
    public function spec(): array
    {
        return [
            'entity' => $this->entity ?: 'leads',
            'match'  => $this->match ?: 'all',
            'rules'  => $this->rules ?: [],
        ];
    }

    /** Huella de la definición: cambia cuando cambian las reglas (llave del caché del conteo). */
    public function specHash(): string
    {
        return md5(json_encode($this->spec()));
    }

    /** Nombre de la lista de Email marketing que se crea al sincronizar. */
    public function emailListName(): string
    {
        return mb_substr('Audiencia: ' . $this->name, 0, 255);
    }
}
