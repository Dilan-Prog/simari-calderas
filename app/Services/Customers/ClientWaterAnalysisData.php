<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\MonitoringEquipment;
use App\Models\WaterAnalysisParameter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Datos de la pestaña «Análisis químico» de la ficha de Clientes v2 (diseño VentasCRM-clients, «chN»
 * y CL_AQ / CL_AQ_VARS). Decisión D3: une dos fuentes reales del cliente.
 *
 *  A. Reporte diario del portal: water_analysis_reports + water_analysis_results, con el rango GLOBAL
 *     del parámetro (water_analysis_parameters.min_value / max_value, Configuración ERP).
 *  B. Monitoreo: monitoring_entries de tipo «reading» (lecturas), con el rango del elemento del programa
 *     (monitoring_program_items.limit_min / limit_max) y el tipo de equipo (monitoring_equipment.type).
 *
 * Variables: las del catálogo real (parámetros por código/nombre). Un elemento de monitoreo se une a un
 * parámetro cuando su nombre normalizado coincide con el nombre, el código o un alias entre paréntesis
 * del parámetro y su unidad normalizada es compatible; si no, es una variable propia.
 *
 * Rango de cada valor: el del registro si lo trae (B), si no el global del parámetro (A, o B unido a un
 * parámetro sin límites propios). Sin rango: se muestra el valor, sin franja, con estado «none» (no cuenta
 * como fuera de rango).
 *
 * Estado de cada valor (igual que el diseño): out si v < lo o v > hi; warn si queda dentro del 5 % del
 * rango cerca de hi, o cerca de lo cuando lo > 0; ok en los demás. El del registro es el peor de sus
 * variables (out > warn > ok); «none» si ninguna variable tiene rango.
 *
 * «Agua de caldera» (filtro `only` del diseño para las gráficas de línea, la dona de resultados y la tabla):
 * el diseño solo dibuja la muestra de caldera. En los datos reales eso es: todos los reportes del portal (A),
 * que no se ligan a ningún equipo y en la práctica son el agua de la caldera del cliente, más las lecturas
 * de monitoreo (B) de equipos tipo «caldera» o sin equipo. Las de torre, chiller, suavizador, ósmosis u
 * otro solo cuentan en las donas de técnico y tipo de muestra. Si el cliente no tiene ninguna muestra de
 * caldera pero sí otras, se usan todas (para no dejar vacías las gráficas) y la tabla dice «Todas las muestras».
 */
class ClientWaterAnalysisData
{
    public const TIPO_PORTAL = 'Reporte diario (portal)';
    public const TIPO_SIN_EQUIPO = 'Monitoreo (sin equipo)';
    public const MAIN_LABEL = 'Agua de caldera';
    public const ALL_LABEL = 'Todas las muestras';
    public const TABLE_LIMIT = 30;

    /** Colores de las variables en la tendencia (los 4 primeros son los del diseño). */
    private const PALETTE = ['#f97316', '#1e3a8a', '#64748b', '#0f766e', '#7c3aed', '#be185d', '#0369a1', '#a16207', '#15803d', '#475569'];

    private const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    /**
     * @return array{count:int, vars:list<array>, records:list<array>, table:array, mainLabel:string, last:?string, cut:?string, defPeriod:string}
     */
    public static function forCustomer(Customer $c): array
    {
        $empty = [
            'count' => 0, 'vars' => [], 'records' => [], 'table' => self::table([], [], self::MAIN_LABEL),
            'mainLabel' => self::MAIN_LABEL, 'last' => null, 'cut' => null, 'defPeriod' => '6m',
        ];

        $lastA = DB::table('water_analysis_reports')->where('customer_id', $c->id)->max('report_date');
        $lastB = DB::table('monitoring_entries as e')
            ->join('monitoring_programs as p', 'p.id', '=', 'e.program_id')
            ->where('p.customer_id', $c->id)->where('e.entry_type', 'reading')
            ->max('e.entry_date');
        $last = max((string) substr((string) $lastA, 0, 10), (string) substr((string) $lastB, 0, 10));
        if ($last === '') {
            return $empty;
        }
        // Corte igual que el diseño: fecha del último registro menos 12 meses (mismo día); entran d > corte.
        $cut = self::cut($last, 12);

        $params = WaterAnalysisParameter::query()->ordered()->get()->keyBy('id');
        $vars = [];      // k => definición
        $records = [];

        // ---- A. Reportes diarios del portal ----
        $reports = DB::table('water_analysis_reports')->where('customer_id', $c->id)
            ->where('report_date', '>', $cut)->orderBy('report_date')->get();
        $results = $reports->isEmpty() ? collect() : DB::table('water_analysis_results')
            ->whereIn('report_id', $reports->pluck('id'))->get()->groupBy('report_id');
        $memberIds = $reports->pluck('recorded_by_member_id')->filter()->unique();
        $members = $memberIds->isEmpty() ? collect() : DB::table('customer_portal_users')
            ->whereIn('id', $memberIds)->get(['id', 'first_name', 'last_name'])->keyBy('id');
        $titular = self::short($c->first_name, $c->last_name) ?: ((string) $c->company ?: '—');

        foreach ($reports as $rep) {
            $rec = self::newRecord(substr((string) $rep->report_date, 0, 10), self::TIPO_PORTAL, 'A', true);
            $m = $rep->recorded_by_member_id ? $members->get($rep->recorded_by_member_id) : null;
            $rec['tec'] = $m ? (self::short($m->first_name, $m->last_name) ?: '—') : $titular;
            foreach ($results->get($rep->id, []) as $res) {
                $p = $params->get($res->parameter_id);
                if (! $p) {
                    continue;
                }
                $k = self::paramKey($p);
                $vars[$k] ??= self::paramVar($p);
                self::put($rec, $k, (float) $res->value, $p->min_value, $p->max_value);
            }
            if ($rec['v']) {
                $records[] = $rec;
            }
        }

        // ---- B. Lecturas de monitoreo ----
        $entries = DB::table('monitoring_entries as e')
            ->join('monitoring_programs as p', 'p.id', '=', 'e.program_id')
            ->join('monitoring_program_items as i', 'i.id', '=', 'e.item_id')
            ->leftJoin('monitoring_equipment as q', 'q.id', '=', 'e.equipment_id')
            ->where('p.customer_id', $c->id)->where('e.entry_type', 'reading')
            ->where('e.entry_date', '>', $cut)
            ->orderBy('e.entry_date')->orderBy('e.id')
            ->get(['e.id', 'e.entry_date', 'e.value', 'e.equipment_id', 'e.recorded_by_user_id', 'e.recorded_by_customer_id',
                'i.name as item_name', 'i.unit as item_unit', 'i.limit_min', 'i.limit_max', 'q.type as eq_type']);
        $userIds = $entries->pluck('recorded_by_user_id')->filter()->unique();
        $users = $userIds->isEmpty() ? collect() : DB::table('users')->whereIn('id', $userIds)->get(['id', 'first_name', 'last_name'])->keyBy('id');
        $custIds = $entries->pluck('recorded_by_customer_id')->filter()->unique();
        $custs = $custIds->isEmpty() ? collect() : DB::table('customers')->whereIn('id', $custIds)->get(['id', 'first_name', 'last_name', 'company'])->keyBy('id');

        $paramIndex = self::paramIndex($params);
        $groups = [];
        foreach ($entries as $e) {
            $d = substr((string) $e->entry_date, 0, 10);
            $gk = $d . '|' . ($e->equipment_id ?? 0);
            if (! isset($groups[$gk])) {
                $tipo = $e->equipment_id ? (MonitoringEquipment::TYPES[$e->eq_type] ?? ucfirst((string) $e->eq_type)) : self::TIPO_SIN_EQUIPO;
                $main = ! $e->equipment_id || $e->eq_type === 'caldera';
                $groups[$gk] = self::newRecord($d, $tipo, 'B', $main);
            }
            if ($groups[$gk]['tec'] === '—') {
                if ($e->recorded_by_user_id && ($u = $users->get($e->recorded_by_user_id))) {
                    $groups[$gk]['tec'] = self::short($u->first_name, $u->last_name) ?: '—';
                } elseif ($e->recorded_by_customer_id && ($cu = $custs->get($e->recorded_by_customer_id))) {
                    $groups[$gk]['tec'] = self::short($cu->first_name, $cu->last_name) ?: ((string) $cu->company ?: '—');
                }
            }
            $p = self::matchParam($paramIndex, (string) $e->item_name, $e->item_unit);
            if ($p) {
                $k = self::paramKey($p);
                $vars[$k] ??= self::paramVar($p);
            } else {
                $k = 'm_' . Str::slug(self::norm($e->item_name) . ' ' . self::normUnit($e->item_unit), '_');
                $vars[$k] ??= [
                    'k' => $k, 'n' => (string) $e->item_name, 'u' => (string) ($e->item_unit ?? ''), 'lo' => null, 'hi' => null,
                    'dec' => 2, 'order' => 1000, 'src' => 'B',
                ];
            }
            $hasOwn = $e->limit_min !== null || $e->limit_max !== null;
            $lo = $hasOwn ? $e->limit_min : ($p ? $p->min_value : null);
            $hi = $hasOwn ? $e->limit_max : ($p ? $p->max_value : null);
            self::put($groups[$gk], $k, (float) $e->value, $lo, $hi);
            // Variable propia de monitoreo: su rango de referencia es el del registro más reciente que lo trae.
            if (! $p && $hasOwn) {
                $vars[$k]['lo'] = $lo === null ? null : (float) $lo;
                $vars[$k]['hi'] = $hi === null ? null : (float) $hi;
            }
        }
        foreach ($groups as $g) {
            $records[] = $g;
        }

        if (! $records) {
            return $empty;
        }

        // Estado del registro: el peor de sus variables.
        $rank = ['none' => 0, 'ok' => 1, 'warn' => 2, 'out' => 3];
        foreach ($records as &$r) {
            $w = 'none';
            foreach ($r['s'] as $s) {
                if ($rank[$s] > $rank[$w]) {
                    $w = $s;
                }
            }
            $r['st'] = $w;
        }
        unset($r);

        usort($records, fn ($a, $b) => [$a['d'], $a['src'], $a['tipo']] <=> [$b['d'], $b['src'], $b['tipo']]);

        $mainLabel = self::MAIN_LABEL;
        if (! array_filter($records, fn ($r) => $r['main'])) {
            foreach ($records as &$r) {
                $r['main'] = true;
            }
            unset($r);
            $mainLabel = self::ALL_LABEL;
        }

        // Solo las variables con algún valor en las muestras principales, en el orden del catálogo.
        $used = [];
        $nonNeg = [];
        foreach ($records as $r) {
            if (! $r['main']) {
                continue;
            }
            foreach ($r['v'] as $k => $v) {
                $used[$k] = true;
                $nonNeg[$k] = ($nonNeg[$k] ?? true) && $v >= 0;
            }
        }
        $list = array_values(array_filter($vars, fn ($v) => isset($used[$v['k']])));
        usort($list, fn ($a, $b) => [$a['order'], $a['n']] <=> [$b['order'], $b['n']]);
        foreach ($list as $i => &$v) {
            $v['c'] = self::PALETTE[$i % count(self::PALETTE)];
            $v['dash'] = $i === 2 ? '5 3' : null;      // la tercera va punteada, como SDT en el diseño
            $v['trend'] = $v['lo'] !== null && $v['hi'] !== null && $v['hi'] > $v['lo'];
            $v['min'] = ($nonNeg[$v['k']] ?? false) && ($v['lo'] === null || $v['lo'] >= 0) ? 0 : null;
            unset($v['order'], $v['src']);
        }
        unset($v);

        // Quita de cada registro las variables que no quedaron en la lista (solo pasa con muestras no principales).
        $keep = array_flip(array_column($list, 'k'));

        return [
            'count' => count($records),
            'vars' => $list,
            'records' => array_map(function ($r) use ($keep) {
                if (! $r['main']) {
                    $r['v'] = array_intersect_key($r['v'], $keep);
                    $r['r'] = array_intersect_key($r['r'], $keep);
                    $r['s'] = array_intersect_key($r['s'], $keep);
                }
                // Objetos JSON (no listas) aunque vengan vacíos.
                $r['v'] = (object) $r['v'];
                $r['r'] = (object) $r['r'];
                $r['s'] = (object) $r['s'];

                return $r;
            }, $records),
            'table' => self::table($list, $records, $mainLabel),
            'mainLabel' => $mainLabel,
            'last' => $last,
            'cut' => $cut,
            'defPeriod' => '6m',
        ];
    }

    /** Estado de un valor contra su rango (regla del diseño). */
    public static function edge(float $v, ?float $lo, ?float $hi): string
    {
        if ($lo === null && $hi === null) {
            return 'none';
        }
        if (($lo !== null && $v < $lo) || ($hi !== null && $v > $hi)) {
            return 'out';
        }
        if ($lo !== null && $hi !== null) {
            $w = ($hi - $lo) * 0.05;
            if (($lo > 0 && $v <= $lo + $w) || $v >= $hi - $w) {
                return 'warn';
            }
        }

        return 'ok';
    }

    /** «AAAA-MM-DD» menos N meses con el mismo día, como el diseño (comparación de cadenas). */
    public static function cut(string $iso, int $months): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', $iso));
        $m -= $months;
        while ($m < 1) {
            $m += 12;
            $y--;
        }

        return sprintf('%04d-%02d-%02d', $y, $m, $d);
    }

    // ------------------------------------------------------------------

    private static function newRecord(string $d, string $tipo, string $src, bool $main): array
    {
        return ['d' => $d, 'tipo' => $tipo, 'tec' => '—', 'src' => $src, 'main' => $main, 'v' => [], 'r' => [], 's' => [], 'st' => 'none'];
    }

    private static function put(array &$rec, string $k, float $v, $lo, $hi): void
    {
        $lo = $lo === null ? null : (float) $lo;
        $hi = $hi === null ? null : (float) $hi;
        if (! is_finite($v)) {
            return;
        }
        $rec['v'][$k] = $v;
        $rec['r'][$k] = [$lo, $hi];
        $rec['s'][$k] = self::edge($v, $lo, $hi);
    }

    private static function paramKey(WaterAnalysisParameter $p): string
    {
        return 'p_' . Str::slug((string) $p->code, '_');
    }

    private static function paramVar(WaterAnalysisParameter $p): array
    {
        return [
            'k' => self::paramKey($p), 'n' => (string) $p->name, 'u' => (string) ($p->unit ?? ''),
            'lo' => $p->min_value, 'hi' => $p->max_value, 'dec' => (int) $p->decimals,
            'order' => (int) $p->sort_order, 'src' => 'A',
        ];
    }

    /** Índice de nombres normalizados → parámetro: nombre, código y alias entre paréntesis («STD/TDS»). */
    private static function paramIndex($params): array
    {
        $idx = [];
        foreach ($params as $p) {
            $names = [self::norm($p->name), self::norm($p->code)];
            if (preg_match('/\(([^)]*)\)/u', (string) $p->name, $mm)) {
                foreach (preg_split('#[/,]#u', $mm[1]) as $alias) {
                    $names[] = self::norm($alias);
                }
                $names[] = self::norm(preg_replace('/\s*\([^)]*\)/u', '', (string) $p->name));
            }
            foreach (array_filter(array_unique($names)) as $n) {
                $idx[$n][] = $p;
            }
        }

        return $idx;
    }

    private static function matchParam(array $idx, string $name, ?string $unit): ?WaterAnalysisParameter
    {
        $u = self::normUnit($unit);
        foreach ($idx[self::norm($name)] ?? [] as $p) {
            $pu = self::normUnit($p->unit);
            // Compatibles: iguales, o una es la otra con aclaración («ppm» y «ppm CaCO₃»).
            if ($u === $pu || ($u !== '' && $pu !== '' && (str_starts_with($pu, $u) || str_starts_with($u, $pu)))) {
                return $p;
            }
        }

        return null;
    }

    private static function norm(?string $s): string
    {
        $s = Str::ascii(mb_strtolower(trim((string) $s)));

        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9]+/', ' ', $s)));
    }

    private static function normUnit(?string $u): string
    {
        $u = str_replace(['µ', 'μ', '₃', '³'], ['u', 'u', '3', '3'], mb_strtolower(trim((string) $u)));
        $u = Str::ascii($u);
        if ($u === '-' || $u === '—') {
            return '';
        }

        return preg_replace('/\s+/', '', $u);
    }

    /** «Arturo Pérez» → «Arturo P.» (como los técnicos del diseño). */
    private static function short(?string $first, ?string $last): string
    {
        $f = trim((string) $first);
        $f = $f === '' ? '' : preg_split('/\s+/u', $f)[0];
        $l = trim((string) $last);

        return trim($f . ($l !== '' ? ' ' . mb_strtoupper(mb_substr($l, 0, 1)) . '.' : ''));
    }

    private static function fmt(float $v, int $dec): string
    {
        $s = number_format($v, max(0, min($dec, 3)), '.', ',');

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    private static function dateTxt(string $iso): string
    {
        [$y, $m, $d] = explode('-', $iso);

        return sprintf('%02d %s %s', (int) $d, self::MONTHS[(int) $m - 1], $y);
    }

    /** Tabla «Últimos registros» (x-sap.mini-table): FECHA · una columna por variable · REGISTRÓ. */
    private static function table(array $vars, array $records, string $mainLabel): array
    {
        $main = array_values(array_filter($records, fn ($r) => $r['main']));
        $total = count($main);
        $main = array_slice(array_reverse($main), 0, self::TABLE_LIMIT);

        $cols = [['label' => 'FECHA', 'type' => 'date']];
        foreach ($vars as $v) {
            $cols[] = ['label' => mb_strtoupper($v['n']) . ($v['u'] !== '' ? ' (' . $v['u'] . ')' : ''), 'right' => true, 'type' => 'number'];
        }
        $cols[] = ['label' => 'REGISTRÓ'];

        $rows = [];
        foreach ($main as $r) {
            $cells = [['v' => self::dateTxt($r['d']), 'sort' => $r['d']]];
            foreach ($vars as $v) {
                $x = $r['v'][$v['k']] ?? null;
                $cells[] = $x === null ? ['v' => ''] : ['v' => self::fmt($x, $v['dec']), 'n' => $x, 'sort' => $x];
            }
            $cells[] = $r['tec'];
            $rows[] = ['cells' => $cells, 'url' => null];
        }

        return [
            'id' => 'analisis-registros',
            'title' => 'Últimos registros',
            'meta' => $total > self::TABLE_LIMIT ? $mainLabel . ' · los ' . self::TABLE_LIMIT . ' más recientes de ' . $total : $mainLabel,
            'columns' => $cols,
            'rows' => $rows,
            'footTotals' => false,
        ];
    }
}
