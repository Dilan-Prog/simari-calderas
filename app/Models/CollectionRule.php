<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CollectionRule extends Model
{
    public const FIELDS = ['tag', 'category_id', 'brand_id', 'price'];
    public const OPERATORS = ['equals', 'greater_than', 'less_than'];

    // group_id: null = grupo implícito (comportamiento previo). Solo se asigna si la columna existe
    // (Collection::supportsRuleGroups()).
    protected $fillable = ['collection_id', 'group_id', 'field', 'operator', 'value'];

    public function collection()
    {
        return $this->belongsTo(Collection::class);
    }

    public function group()
    {
        return $this->belongsTo(CollectionRuleGroup::class, 'group_id');
    }
}
