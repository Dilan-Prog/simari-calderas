<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Grupo de condiciones de una colección automática. `match` (all|any) combina
 * las reglas del grupo; collections.match_type combina los grupos entre sí.
 */
class CollectionRuleGroup extends Model
{
    public const MATCHES = ['all', 'any'];

    protected $fillable = ['collection_id', 'match', 'sort_order'];

    public function collection()
    {
        return $this->belongsTo(Collection::class);
    }

    public function rules()
    {
        return $this->hasMany(CollectionRule::class, 'group_id')->orderBy('id');
    }
}
