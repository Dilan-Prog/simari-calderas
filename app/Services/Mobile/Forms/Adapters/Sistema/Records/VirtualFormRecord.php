<?php

namespace App\Services\Mobile\Forms\Adapters\Sistema\Records;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * «Registro» de solo lectura para los formularios de configuración de la app
 * (settings, erp-settings, devops), que no tienen una fila natural en la base:
 * cada formulario es una fila fija con id, `form`, `title`, `subtitle` y
 * `updated_at` (la fecha más reciente de lo que agrupa, para la versión).
 *
 * Es un modelo Eloquent normal sobre una tabla derivada (SELECT … UNION ALL …)
 * con el alias de una tabla real, así que el motor y ModuleCatalog lo consultan
 * igual que cualquier otro (whereKey, paginate, count) sin saber que es virtual.
 * Nunca se guarda ni se borra: los adaptadores escriben con los controladores
 * del panel.
 */
abstract class VirtualFormRecord extends Model
{
    public const CREATED_AT = null;

    public const UPDATED_AT = 'updated_at';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $guarded = [];

    protected $casts = ['id' => 'integer', 'updated_at' => 'datetime'];

    /**
     * Formularios fijos: id => [form, title, subtitle, version_sql]. `version_sql`
     * es una subconsulta escalar (SQL fijo, sin datos del usuario) que da el
     * `updated_at` del registro, o null.
     *
     * @return array<int, array{form:string, title:string, subtitle:string, version_sql:?string}>
     */
    abstract public static function forms(): array;

    /** SQL de la tabla derivada (solo literales fijos de forms()). */
    public static function derivedSql(): string
    {
        $pdo = DB::connection()->getPdo();
        $selects = [];
        foreach (static::forms() as $id => $f) {
            $selects[] = sprintf(
                'select %d as id, %s as form, %s as title, %s as subtitle, %s as updated_at',
                (int) $id,
                $pdo->quote($f['form']),
                $pdo->quote($f['title']),
                $pdo->quote($f['subtitle'] ?? ''),
                $f['version_sql'] ?? 'null'
            );
        }

        return implode(' union all ', $selects);
    }

    public function newModelQuery(): Builder
    {
        $builder = parent::newModelQuery();
        $builder->getQuery()->from(DB::raw('(' . static::derivedSql() . ') as ' . $this->getTable()));

        return $builder;
    }

    /** El formulario de este registro (p. ej. 'smtp'). */
    public function formKey(): string
    {
        return (string) ($this->attributes['form'] ?? static::forms()[(int) $this->getKey()]['form'] ?? '');
    }

    /** Registro por id sin consultar la base (lo usan las pruebas y los adaptadores). */
    public static function make(int $id): static
    {
        $f = static::forms()[$id] ?? null;
        if (! $f) {
            throw new LogicException("Formulario {$id} inexistente.");
        }
        $record = (new static())->newFromBuilder([
            'id' => $id, 'form' => $f['form'], 'title' => $f['title'], 'subtitle' => $f['subtitle'] ?? '', 'updated_at' => null,
        ]);

        return $record;
    }

    // Accesores para que ModuleCatalogValidator acepte list.title/subtitle (la
    // tabla real del alias no tiene esas columnas).
    public function getTitleAttribute($value): string
    {
        return (string) $value;
    }

    public function getSubtitleAttribute($value): string
    {
        return (string) $value;
    }

    public function getFormAttribute($value): string
    {
        return (string) $value;
    }

    public function save(array $options = []): bool
    {
        throw new LogicException('Registro virtual de la app: no se guarda.');
    }

    public function delete(): ?bool
    {
        throw new LogicException('Registro virtual de la app: no se borra.');
    }
}
