<?php

namespace App\Support\LogisticsV2;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Logística v2 (Envíos, Recolecciones, Paqueterías) — utilidades de la hoja ALV (SAP.Grid) compartidas por los tres
 * listados: normaliza columnas, filtros por columna (cf[key]), orden y paginación sobre filas ya armadas en memoria
 * (los tres catálogos son chicos: cientos de filas). Mismo contrato de respuesta que Pipelines v2 / Pagos v2:
 * {rows, total, page, per_page, last_page, totals, kpis}.
 */
class Grid
{
    public const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];

    /** Completa las columnas con los valores por omisión de SAP.Grid. */
    public static function columns(array $cols): array
    {
        return array_map(fn ($c) => $c + [
            'title' => $c['label'], 'editable' => false, 'sortable' => true, 'filterable' => true, 'frozen' => false,
            'sum' => false, 'required' => false, 'visible' => true,
        ], $cols);
    }

    public static function norm(?string $s): string
    {
        $s = mb_strtolower(trim((string) $s));

        return strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    }

    /** Búsqueda libre: todas las palabras deben aparecer en el texto de búsqueda de la fila (_search). */
    public static function search(Collection $rows, ?string $q): Collection
    {
        $words = array_filter(preg_split('/\s+/', self::norm($q)) ?: []);
        if (! $words) {
            return $rows;
        }

        return $rows->filter(function ($r) use ($words) {
            $hay = self::norm($r['_search'] ?? '');
            foreach ($words as $w) {
                if (! str_contains($hay, $w)) {
                    return false;
                }
            }

            return true;
        })->values();
    }

    /** Filtros por columna (cf[key]): enum = lista separada por comas; int/money = «>10», «2-8»; texto = contiene. */
    public static function filterColumns(Collection $rows, array $columns, Request $request): Collection
    {
        foreach ((array) $request->input('cf', []) as $key => $expr) {
            if (! is_string($expr) || $expr === '') {
                continue;
            }
            $col = collect($columns)->firstWhere('key', $key);
            if (! $col) {
                continue;
            }
            if ($col['type'] === 'enum') {
                $vals = explode(',', $expr);
                $rows = $rows->filter(fn ($r) => in_array((string) ($r[$key] ?? ''), $vals, true) || (in_array('__null__', $vals, true) && ($r[$key] ?? '') === ''));
            } elseif (in_array($col['type'], ['int', 'money'], true)) {
                $rows = $rows->filter(fn ($r) => self::numMatch((float) ($r[$key] ?? 0), $expr));
            } else {
                $needle = self::norm($expr);
                $labelKey = $col['labelKey'] ?? $key;
                $rows = $rows->filter(fn ($r) => str_contains(self::norm((string) ($r[$labelKey] ?? $r[$key] ?? '')), $needle));
            }
        }

        return $rows->values();
    }

    public static function numMatch(float $v, string $expr): bool
    {
        $e = str_replace([' ', '$', ','], '', $expr);
        if (preg_match('/^(>=|<=|>|<|=)?(-?\d+(?:\.\d+)?)$/', $e, $m)) {
            $n = (float) $m[2];

            return match ($m[1]) { '>' => $v > $n, '<' => $v < $n, '>=' => $v >= $n, '<=' => $v <= $n, default => abs($v - $n) < 0.005 };
        }
        if (preg_match('/^(-?\d+(?:\.\d+)?)-(-?\d+(?:\.\d+)?)$/', $e, $m)) {
            return $v >= (float) $m[1] && $v <= (float) $m[2];
        }

        return true;
    }

    /**
     * Orden por columna (sort_col / sort_dir). $sortKeys: columna → campo de la fila con el valor ordenable
     * (p. ej. fechas en aaaa-mm-dd). Sin columna válida se respeta el orden de llegada.
     */
    public static function sort(Collection $rows, Request $request, array $sortKeys): Collection
    {
        $col = (string) $request->input('sort_col', '');
        if (! isset($sortKeys[$col])) {
            return $rows->values();
        }
        $key = $sortKeys[$col];
        $dir = $request->input('sort_dir') === 'desc' ? -1 : 1;

        return $rows->sort(function ($a, $b) use ($key, $dir) {
            $x = $a[$key] ?? null;
            $y = $b[$key] ?? null;
            if ($x === null || $x === '') {
                return ($y === null || $y === '') ? 0 : 1;
            }
            if ($y === null || $y === '') {
                return -1;
            }
            $c = is_string($x) && ! is_numeric($x) ? strcmp(self::norm($x), self::norm((string) $y)) : ($x <=> $y);

            return ($c ?: ($a['id'] <=> $b['id'])) * $dir;
        })->values();
    }

    public static function perPage(Request $request, int $default = 20): int
    {
        $v = $request->input('per_page');
        if ($v === 'all') {
            return 5000;
        }
        $n = (int) $v;

        return $n >= 1 ? min($n, 5000) : $default;
    }

    /** Respuesta de la hoja: pagina y quita los campos internos (los que empiezan con «_»). */
    public static function respond(Collection $rows, Request $request, array $extra = [], int $default = 20): JsonResponse
    {
        $total = $rows->count();
        $perPage = self::perPage($request, $default);
        $lastPage = max(1, (int) ceil($total / max(1, $perPage)));
        $page = min(max(1, (int) $request->input('page', 1)), $lastPage);
        $slice = $rows->slice(($page - 1) * $perPage, $perPage)
            ->map(fn ($r) => array_filter($r, fn ($k) => ! str_starts_with((string) $k, '_'), ARRAY_FILTER_USE_KEY))
            ->values();

        return response()->json(array_merge([
            'rows' => $slice,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
        ], $extra));
    }

    /** Filas por página del usuario (sap_grid / user_preferences) + opciones de «Mostrar». */
    public static function perPageConfig(string $gridKey, int $default = 20): array
    {
        return ['perPage' => self::PER_PAGE_OPTIONS] + \App\Support\SapGridPrefs::perPageConfig($gridKey, $default);
    }

    public static function tableExportUrl(): string
    {
        return \Illuminate\Support\Facades\Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : url('/admin/sap/tabla/exportar');
    }

    public static function can(string $module, string $action): bool
    {
        $u = auth()->user();

        return $u !== null && $u->hasPermission($module, $action);
    }

    /** Número a 2 decimales con «$». */
    public static function money($n): string
    {
        return '$' . number_format((float) $n, 2);
    }

    /** Usuario → «Nombre Apellido». */
    public static function userName($u): string
    {
        return $u ? trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) : '';
    }
}
