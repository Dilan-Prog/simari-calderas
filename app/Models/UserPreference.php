<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Preferencia personal de un usuario del panel (valor JSON por clave). */
class UserPreference extends Model
{
    protected $table = 'user_preferences';

    protected $fillable = ['user_id', 'key', 'value'];

    protected $casts = ['value' => 'array'];

    public static function get(int $userId, string $key, $default = null)
    {
        $row = static::query()->where('user_id', $userId)->where('key', $key)->first();

        return $row ? $row->value : $default;
    }

    public static function put(int $userId, string $key, $value): void
    {
        static::query()->updateOrCreate(['user_id' => $userId, 'key' => $key], ['value' => $value]);
    }
}
