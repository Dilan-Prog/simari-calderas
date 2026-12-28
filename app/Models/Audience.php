<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Audiencia: segmento de leads y/o clientes.
 *  - type 'rules' (dinámica): definida por reglas (ver App\Services\AudienceBuilder); los miembros se calculan al vuelo.
 *  - type 'manual' (personalizada, 13 dic 2026): leads o clientes agregados a mano (tabla audience_members), p. ej. desde
 *    el Inbox con «Agregar a audiencia…». No usa reglas.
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

    public const TYPE_RULES = 'rules';
    public const TYPE_MANUAL = 'manual';

    public const TYPES = [
        self::TYPE_RULES  => 'Dinámica por reglas',
        self::TYPE_MANUAL => 'Personalizada manual',
    ];

    protected $attributes = [
        'type' => self::TYPE_RULES,
    ];

    protected $fillable = [
        'name', 'description', 'type', 'entity', 'match', 'rules',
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

    /** Filas de miembros manuales (solo audiencias personalizadas). */
    public function members(): HasMany
    {
        return $this->hasMany(AudienceMember::class);
    }

    /** Leads miembros (solo audiencias personalizadas). */
    public function memberLeads(): BelongsToMany
    {
        return $this->belongsToMany(Lead::class, 'audience_members')->withPivot(['source', 'added_by'])->withTimestamps();
    }

    /** Clientes miembros (solo audiencias personalizadas). */
    public function memberCustomers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'audience_members')->withPivot(['source', 'added_by'])->withTimestamps();
    }

    public function isManual(): bool
    {
        return $this->type === self::TYPE_MANUAL;
    }

    public function scopeManual($q)
    {
        return $q->where('type', self::TYPE_MANUAL);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? (string) $this->type;
    }

    public function getEntityLabelAttribute(): string
    {
        return self::ENTITIES[$this->entity] ?? $this->entity;
    }

    /** Definición que consume AudienceBuilder (también sirve para la vista previa sin guardar). */
    public function spec(): array
    {
        if ($this->isManual()) {
            // Personalizada: solo sus miembros manuales (leads); AudienceBuilder no aplica reglas.
            return [
                'type'        => self::TYPE_MANUAL,
                'audience_id' => (int) $this->id,
                'entity'      => 'leads',
                'match'       => 'all',
                'rules'       => [],
            ];
        }

        // Dinámica: igual que siempre (sin llave type para no cambiar la huella del caché).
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
