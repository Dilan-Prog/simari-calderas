<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;

/**
 * Formato único de fechas en las pantallas v2 (capa SAP): DD/MM/AAAA y, con hora, «DD/MM/AAAA HH:MM».
 * Mismo formato que SAP.date.format() en public/js/admin/sap/sap-datepicker.js.
 * Los tiempos relativos («hace 2 h») no pasan por aquí.
 *
 *   SapDate::d('2026-12-30')              → '30/12/2026'
 *   SapDate::dt('2026-12-30 14:30:00')    → '30/12/2026 14:30'
 *   SapDate::parse('30/12/2026')          → '2026-12-30' (null si no es una fecha real)
 * Blade: @sapDate($x) y @sapDateTime($x).
 */
class SapDate
{
    public const DATE = 'd/m/Y';

    public const DATETIME = 'd/m/Y H:i';

    public static function d($value, string $empty = ''): string
    {
        $c = self::carbon($value);

        return $c ? $c->format(self::DATE) : $empty;
    }

    public static function dt($value, string $empty = ''): string
    {
        $c = self::carbon($value);

        return $c ? $c->format(self::DATETIME) : $empty;
    }

    /** Texto DD/MM/AAAA (también D/M/AAAA, DD-MM-AAAA o aaaa-mm-dd) → aaaa-mm-dd, o null si no es una fecha real. */
    public static function parse($text): ?string
    {
        $t = trim((string) $text);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $t, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$#', $t, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    /** aaaa-mm-dd para el value oculto de un campo de fecha. */
    public static function iso($value): string
    {
        $c = self::carbon($value);

        return $c ? $c->format('Y-m-d') : '';
    }

    private static function carbon($value): ?Carbon
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->setTimezone(config('app.timezone'));
        }
        $s = trim((string) $value);
        if (str_starts_with($s, '0000-00-00')) {
            return null;
        }
        if (($iso = self::parse($s)) !== null) {
            return Carbon::createFromFormat('!Y-m-d', $iso);
        }
        try {
            return Carbon::parse($s)->setTimezone(config('app.timezone'));
        } catch (\Throwable $e) {
            return null;
        }
    }
}
