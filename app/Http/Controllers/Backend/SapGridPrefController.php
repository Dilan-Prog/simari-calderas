<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\UserPreference;
use App\Support\SapGridPrefs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Filas por página por defecto de una hoja SAP, por usuario (ver SapGridPrefs). */
class SapGridPrefController extends Controller
{
    public function perPage(Request $request, string $grid): JsonResponse
    {
        abort_unless(preg_match('/^[a-z0-9][a-z0-9.\-]{1,39}$/', $grid) === 1, 404);
        $raw = $request->input('per_page');
        $value = $raw === null || $raw === '' ? null : SapGridPrefs::clean(is_int($raw) ? $raw : (string) $raw);
        if ($raw !== null && $raw !== '' && $value === null) {
            return response()->json(['message' => 'Elige un número de filas entre 1 y ' . SapGridPrefs::MAX . ' o «Todos».'], 422);
        }
        $uid = (int) auth()->id();
        if ($value === null) {
            UserPreference::query()->where('user_id', $uid)->where('key', SapGridPrefs::key($grid))->delete();
        } else {
            UserPreference::put($uid, SapGridPrefs::key($grid), $value);
        }

        return response()->json(['ok' => true, 'per_page' => $value]);
    }
}
