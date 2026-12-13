<?php

namespace App\Http\Controllers\Backend\Nav;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Páginas del header nuevo (sin menú lateral) y la carga inicial que el header pinta sin pedir nada al servidor.
 * Contrato: side-session-notes/contratos-fase6-navegacion.md (sección A).
 */
class NavPagesController extends Controller
{
    public const DEFAULT_PREFS = ['iconStyle' => 'carpetas', 'navMode' => 'arbol', 'position' => 'inicio'];

    private static ?array $payloadCache = null;
    private static ?int $payloadUser = null;

    public function home()
    {
        return view('admin.nav.home');
    }

    public function preferences()
    {
        $user = auth()->user();

        return view('admin.nav.preferences', [
            'prefs' => self::payload($user instanceof User ? $user : null)['prefs'],
        ]);
    }

    /** ¿Se usa el header nuevo en lugar del menú lateral? (setting `ui.sap_nav`). */
    public static function headerOn(): bool
    {
        if (! auth()->check()) {
            return false;
        }
        if (class_exists(\App\Support\SapNav::class) && method_exists(\App\Support\SapNav::class, 'enabled')) {
            return (bool) \App\Support\SapNav::enabled();
        }
        $v = Setting::get('ui.sap_nav', '0');

        return $v === true || $v === 1 || $v === '1' || $v === 'true';
    }

    /** URLs que usa sap-nav.js (también cuando no hay header, p. ej. el botón Buscar de las páginas SAP). */
    public static function config(): array
    {
        $r = fn (string $name, array $p = []) => Route::has($name) ? route($name, $p) : null;

        return [
            'tree'        => $r('admin.nav.tree'),
            'favorite'    => $r('admin.nav.favorite'),
            'recent'      => $r('admin.nav.recent'),
            'summary'     => Route::has('admin.nav.summary') ? route('admin.nav.summary', ['moduleKey' => '__KEY__']) : null,
            'savePrefs'   => $r('admin.nav.preferences.update'),
            'preferences' => $r('admin.nav.preferences'),
            'home'        => $r('admin.nav.home') ?? $r('admin.dashboard'),
        ];
    }

    /**
     * Misma forma que GET /admin/nav/arbol: {sections, favorites, recents, prefs}.
     * Usa AdminNav::payload() si NAV-BE lo expone; si no, lo arma con tree()/flat() y las tablas.
     */
    public static function payload(?User $user): array
    {
        $empty = ['sections' => [], 'favorites' => [], 'recents' => [], 'prefs' => self::DEFAULT_PREFS];
        if (! $user || ! class_exists(\App\Support\AdminNav::class)) {
            return $empty;
        }
        if (self::$payloadCache !== null && self::$payloadUser === $user->id) {
            return self::$payloadCache;
        }

        try {
            $nav = app(\App\Support\AdminNav::class);
            if (method_exists($nav, 'payload')) {
                $out = array_replace($empty, (array) $nav->payload($user));
            } else {
                $out = $empty;
                $out['sections'] = array_values((array) $nav->tree($user));
                $flat = method_exists($nav, 'flat') ? collect($nav->flat($user))->keyBy('key') : collect();

                if (Schema::hasTable('user_nav_items')) {
                    $rows = DB::table('user_nav_items')->where('user_id', $user->id)->orderByDesc('used_at')->get();
                    $out['favorites'] = $rows->where('kind', 'fav')->pluck('item_key')
                        ->filter(fn ($k) => $flat->isEmpty() || $flat->has($k))->values()->all();
                    $out['recents'] = $rows->where('kind', 'recent')->take(8)
                        ->map(fn ($r) => $flat->get($r->item_key))->filter()
                        ->map(fn ($i) => ['key' => $i['key'], 'label' => $i['label'], 'path' => $i['path'] ?? $i['label'], 'url' => $i['url'] ?? null])
                        ->values()->all();
                }
                if (class_exists(\App\Models\UserPreference::class) && method_exists(\App\Models\UserPreference::class, 'get')) {
                    foreach (['navigation', 'nav'] as $key) {
                        $p = \App\Models\UserPreference::get($user->id, $key, null);
                        if (is_array($p)) {
                            $out['prefs'] = array_replace($out['prefs'], array_intersect_key($p, self::DEFAULT_PREFS));
                            break;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            report($e);
            $out = $empty;
        }

        $out['prefs'] = self::cleanPrefs((array) ($out['prefs'] ?? []));
        self::$payloadUser = $user->id;

        return self::$payloadCache = $out;
    }

    public static function cleanPrefs(array $p): array
    {
        $allowed = ['iconStyle' => ['iconos', 'carpetas'], 'navMode' => ['arbol', 'columnas'], 'position' => ['inicio', 'centro', 'final']];
        $out = self::DEFAULT_PREFS;
        foreach ($allowed as $k => $vals) {
            if (isset($p[$k]) && in_array($p[$k], $vals, true)) {
                $out[$k] = $p[$k];
            }
        }

        return $out;
    }

    /** Solo para pruebas: olvida la carga memorizada de esta petición. */
    public static function flushPayload(): void
    {
        self::$payloadCache = null;
        self::$payloadUser = null;
    }
}
