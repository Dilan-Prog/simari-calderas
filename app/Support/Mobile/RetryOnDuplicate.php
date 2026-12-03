<?php

namespace App\Support\Mobile;

use Closure;
use Illuminate\Database\QueryException;

/**
 * Reintenta una operación cuando choca con una llave única (MySQL 1062), típico de
 * los folios calculados con max()+1 sin bloqueo (PO, PRY, REQ, PRD, TRA, CNT, REC,
 * COT, NEG, REM…). La operación debe ser transaccional para que el intento fallido
 * no deje nada a medias.
 */
class RetryOnDuplicate
{
    /**
     * @template T
     * @param  Closure(): T  $operation
     * @return T
     */
    public static function run(Closure $operation, int $attempts = 3)
    {
        $try = 0;
        while (true) {
            try {
                return $operation();
            } catch (QueryException $e) {
                $try++;
                if (! self::isDuplicate($e) || $try >= $attempts) {
                    throw $e;
                }
                usleep(random_int(20_000, 120_000));
            }
        }
    }

    public static function isDuplicate(QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062 || ($e->getCode() === '23000' && str_contains($e->getMessage(), 'Duplicate'));
    }
}
