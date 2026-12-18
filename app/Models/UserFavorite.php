<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Favorito de un usuario (estrella de la vista SAP). `entity_type` = 'product', … */
class UserFavorite extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'entity_type', 'entity_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function isFavorite(int $userId, string $type, int $id): bool
    {
        return static::where(['user_id' => $userId, 'entity_type' => $type, 'entity_id' => $id])->exists();
    }

    /** Alterna la estrella y devuelve el estado final (true = quedó como favorito). */
    public static function toggle(int $userId, string $type, int $id): bool
    {
        $existing = static::where(['user_id' => $userId, 'entity_type' => $type, 'entity_id' => $id])->first();
        if ($existing) {
            $existing->delete();

            return false;
        }
        static::create(['user_id' => $userId, 'entity_type' => $type, 'entity_id' => $id]);

        return true;
    }

    /** Ids favoritos del usuario para un tipo de entidad. */
    public static function idsFor(int $userId, string $type): array
    {
        return static::where(['user_id' => $userId, 'entity_type' => $type])->pluck('entity_id')->map(fn ($v) => (int) $v)->all();
    }
}
