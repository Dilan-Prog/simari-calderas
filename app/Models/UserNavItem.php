<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Favorito ('fav') o reciente ('recent') del header SAP. */
class UserNavItem extends Model
{
    public const FAV = 'fav';
    public const RECENT = 'recent';
    public const MAX_RECENTS = 8;

    public $timestamps = false;

    protected $table = 'user_nav_items';

    protected $fillable = ['user_id', 'kind', 'item_key', 'used_at'];

    protected $casts = ['used_at' => 'datetime'];
}
