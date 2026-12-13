<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** Fila de la plantilla de especificaciones de una categoría (fase 6). Obligatoria = solo aviso. */
class CategorySpecTemplate extends Model
{
    protected $table = 'category_spec_templates';

    protected $fillable = ['category_id', 'name', 'unit', 'is_required', 'sort_order'];

    protected $casts = ['is_required' => 'boolean', 'sort_order' => 'integer'];

    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public static function available(): bool
    {
        return Schema::hasTable('category_spec_templates');
    }

    /**
     * Plantilla que aplica a una categoría: la suya más la de sus categorías padre (de la raíz hacia abajo).
     * Si un nombre se repite, gana la categoría más específica.
     *
     * @return array<int, array{name:string, unit:?string, required:bool, category:string}>
     */
    public static function forCategory(?int $categoryId): array
    {
        if (!$categoryId || !self::available()) {
            return [];
        }
        $chain = [];
        $seen = [];
        $id = $categoryId;
        while ($id && !isset($seen[$id]) && count($chain) < 10) {
            $seen[$id] = true;
            $cat = Category::find($id, ['id', 'name', 'parent_id']);
            if (!$cat) {
                break;
            }
            array_unshift($chain, $cat);
            $id = $cat->parent_id;
        }
        $rows = [];
        foreach ($chain as $cat) {
            foreach (self::where('category_id', $cat->id)->orderBy('sort_order')->orderBy('id')->get() as $t) {
                $rows[mb_strtolower($t->name)] = [
                    'name' => $t->name, 'unit' => $t->unit, 'required' => (bool) $t->is_required, 'category' => $cat->name,
                ];
            }
        }

        return array_values($rows);
    }
}
