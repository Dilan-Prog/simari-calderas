<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Estrella de favorito por usuario (tabla user_favorites, entity_type 'product').
 */
class FavoriteController extends Controller
{
    public function toggle(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id'  => 'required|integer|exists:products,id',
            'fav' => 'nullable|boolean',
        ]);

        $where = ['user_id' => auth()->id(), 'entity_type' => 'product', 'entity_id' => (int) $data['id']];
        $exists = DB::table('user_favorites')->where($where)->exists();
        $want = array_key_exists('fav', $data) && $data['fav'] !== null ? (bool) $data['fav'] : !$exists;

        if ($want && !$exists) {
            DB::table('user_favorites')->insert($where + ['created_at' => now()]);
        } elseif (!$want && $exists) {
            DB::table('user_favorites')->where($where)->delete();
        }

        return response()->json(['ok' => true, 'fav' => $want, 'favorite' => $want]);
    }
}
