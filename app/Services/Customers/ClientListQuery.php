<?php

namespace App\Services\Customers;

use App\Models\AdVisit;
use App\Models\Audience;
use App\Models\Customer;
use App\Services\AudienceBuilder;
use App\Support\ClientCatalogs;
use App\Support\SapAudiencesUi;
use App\Support\TrafficChannel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Consulta del «Índice de clientes» (Clientes v2): búsqueda, filtros del diseño (estado, etiqueta,
 * Llegó por), filtros por columna y orden. La usan la hoja (data) y «Exportar a Excel»,
 * así la descarga trae exactamente lo que la hoja muestra.
 */
class ClientListQuery
{
    /** Columnas de la hoja que admiten orden y filtro: key => tipo ('text' | 'enum'). */
    public const COLUMNS = [
        'company' => 'text',
        'name' => 'text',
        'contact' => 'text',
        'rfc' => 'text',
        'tags' => 'text',
        'tipo' => 'enum',
        'city' => 'text',
        'website' => 'text',
        'audiences' => 'text',
        'channel' => 'enum',
        'status' => 'enum',
    ];

    public function build(Request $request): Builder
    {
        $query = Customer::query()->select('customers.*');

        $this->applySearch($query, (string) $request->input('q', ''));

        $status = $this->listOf($request->input('status'));
        $status = array_values(array_intersect($status, array_keys(ClientCatalogs::STATUS)));
        if ($status) {
            $query->whereIn('customers.status', $status);
        }

        $tags = array_values(array_filter(array_map('intval', $this->listOf($request->input('tag')))));
        if ($tags) {
            $query->whereExists(fn ($q) => $q->from('customer_tag')
                ->whereColumn('customer_tag.customer_id', 'customers.id')
                ->whereIn('customer_tag.tag_id', $tags));
        }

        $channel = array_values(array_intersect($this->listOf($request->input('channel')), array_keys(TrafficChannel::all())));
        if ($channel && AdVisit::supportsChannel()) {
            $query->whereIn('customers.channel', $channel);
        }

        foreach ((array) $request->input('cf', []) as $key => $expr) {
            if (!is_string($key) || !$this->hasColumn($key) || !is_scalar($expr) || trim((string) $expr) === '') {
                continue;
            }
            $this->applyColumnFilter($query, $key, trim((string) $expr));
        }

        return $query;
    }

    public function applySort(Builder $query, Request $request): void
    {
        $key = (string) $request->input('sort_col', '');
        $dir = strtolower((string) $request->input('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        if ($this->hasColumn($key) && $key !== 'audiences') {
            $query->orderByRaw($this->sortExpression($key) . ' ' . $dir);
        } else {
            $query->orderBy('customers.company')->orderBy('customers.first_name');
        }
        $query->orderBy('customers.id');
    }

    /** «Llegó por» solo existe después de su migración; «Audiencias», si el usuario puede verlas. */
    private function hasColumn(string $key): bool
    {
        return isset(self::COLUMNS[$key]) && match ($key) {
            'channel' => AdVisit::supportsChannel(),
            'audiences' => SapAudiencesUi::enabled(),
            default => true,
        };
    }

    /** Cada palabra debe aparecer en empresa, nombre, correo, teléfono o RFC (la intercalación de la BD ignora acentos y mayúsculas). */
    public function applySearch(Builder $query, string $q): void
    {
        $words = preg_split('/\s+/u', trim($q), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach (array_slice($words, 0, 8) as $word) {
            $like = '%' . $this->escapeLike($word) . '%';
            $query->where(function ($w) use ($like) {
                $w->where('customers.company', 'like', $like)
                    ->orWhere('customers.first_name', 'like', $like)
                    ->orWhere('customers.last_name', 'like', $like)
                    ->orWhere('customers.email', 'like', $like)
                    ->orWhere('customers.phone', 'like', $like)
                    ->orWhere('customers.rfc', 'like', $like);
            });
        }
    }

    private function applyColumnFilter(Builder $query, string $key, string $expr): void
    {
        if (self::COLUMNS[$key] === 'enum') {
            $values = array_values(array_filter(array_map('trim', explode(',', $expr)), fn ($v) => $v !== ''));
            $column = ['tipo' => 'customers.tipo_persona', 'channel' => 'customers.channel'][$key] ?? 'customers.status';
            if (in_array('__null__', $values, true)) {
                $values = array_values(array_diff($values, ['__null__']));
                $query->where(function ($q) use ($column, $values) {
                    $q->whereNull($column)->orWhere($column, '');
                    if ($values) {
                        $q->orWhereIn($column, $values);
                    }
                });

                return;
            }
            if ($values) {
                $query->whereIn($column, $values);
            }

            return;
        }

        $like = '%' . $this->escapeLike($expr) . '%';
        if ($key === 'tags') {
            $query->whereExists(fn ($q) => $q->from('customer_tag')
                ->join('tags', 'tags.id', '=', 'customer_tag.tag_id')
                ->whereColumn('customer_tag.customer_id', 'customers.id')
                ->where('tags.name', 'like', $like));

            return;
        }
        if ($key === 'audiences') {
            $audiences = Audience::query()->where('name', 'like', $like)->get();
            $query->where(function ($q) use ($audiences) {
                $q->whereRaw('0 = 1');
                foreach ($audiences as $a) {
                    foreach (self::audienceCustomerIds($a) as $ids) {
                        $q->orWhereIn('customers.id', $ids);
                    }
                }
            });

            return;
        }
        $query->whereRaw($this->textExpression($key) . ' LIKE ?', [$like]);
    }

    /** Expresión SQL del texto que muestra la columna (filtro «contiene»). */
    private function textExpression(string $key): string
    {
        return match ($key) {
            'company' => "COALESCE(customers.company, '')",
            'name' => "CONCAT(COALESCE(customers.first_name, ''), ' ', COALESCE(customers.last_name, ''))",
            'contact' => "CONCAT(COALESCE(customers.email, ''), ' · ', COALESCE(customers.phone, ''))",
            'rfc' => "COALESCE(customers.rfc, '')",
            'website' => "COALESCE(customers.website, '')",
            'city' => 'COALESCE(' . self::citySql() . ", '')",
            default => "''",
        };
    }

    private function sortExpression(string $key): string
    {
        return match ($key) {
            'tags' => '(SELECT MIN(tags.name) FROM customer_tag JOIN tags ON tags.id = customer_tag.tag_id WHERE customer_tag.customer_id = customers.id)',
            'tipo' => 'customers.tipo_persona',
            'channel' => 'customers.channel',
            'status' => 'customers.status',
            default => $this->textExpression($key),
        };
    }

    /** «Ciudad, Estado» de la dirección fiscal (o la predeterminada, o la primera). */
    public static function citySql(): string
    {
        return "(SELECT NULLIF(CONCAT_WS(', ', NULLIF(ca.city, ''), NULLIF(ca.state, '')), '') FROM customer_addresses ca "
            . "WHERE ca.customer_id = customers.id ORDER BY (ca.label = 'fiscal') DESC, ca.is_default DESC, ca.id LIMIT 1)";
    }

    /** [customer_id => «Ciudad, Estado»] para las filas de la página, sin N+1. */
    public static function citiesFor(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $out = [];
        DB::table('customer_addresses')->whereIn('customer_id', $ids)
            ->orderByRaw("(label = 'fiscal') DESC")->orderByDesc('is_default')->orderBy('id')
            ->get(['customer_id', 'city', 'state'])
            ->each(function ($a) use (&$out) {
                if (isset($out[$a->customer_id])) {
                    return;
                }
                $out[$a->customer_id] = implode(', ', array_filter([trim((string) $a->city), trim((string) $a->state)], fn ($x) => $x !== ''));
            });

        return $out;
    }

    /** [customer_id => [['id'=>..,'name'=>..], …]] */
    public static function tagsFor(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $out = [];
        DB::table('customer_tag')->join('tags', 'tags.id', '=', 'customer_tag.tag_id')
            ->whereIn('customer_tag.customer_id', $ids)->orderBy('tags.name')
            ->get(['customer_tag.customer_id', 'tags.id', 'tags.name'])
            ->each(function ($t) use (&$out) {
                $out[$t->customer_id][] = ['id' => (int) $t->id, 'name' => $t->name];
            });

        return $out;
    }

    /**
     * [customer_id => [['id', 'name', 'manual'], …]]: a mano o por regla, del cliente o de alguno de sus leads
     * (lo mismo que dice la tarjeta «Audiencias» de su ficha).
     */
    public static function audiencesFor(array $ids): array
    {
        $out = [];
        if ($ids) {
            foreach (Audience::query()->orderBy('name')->get() as $a) {
                $found = [];
                foreach (self::audienceCustomerIds($a) as $column => $q) {
                    // Una regla dañada no debe tumbar la lista: se reporta y esa audiencia se omite.
                    $found = array_merge($found, rescue(fn () => $q->whereIn($column, $ids)->pluck($column)->all(), []));
                }
                foreach (array_unique($found) as $id) {
                    $out[$id][] = ['id' => (int) $a->id, 'name' => $a->name, 'manual' => $a->isManual()];
                }
            }
        }

        return $out;
    }

    /** @return array<string, \Illuminate\Database\Query\Builder> columna => consulta con los id de cliente de la audiencia */
    private static function audienceCustomerIds(Audience $a): array
    {
        return rescue(function () use ($a) {
            $b = app(AudienceBuilder::class);
            $spec = $a->spec();

            return array_filter([
                'customers.id' => $b->customerQuery($spec)?->toBase()->select('customers.id'),
                'leads.customer_id' => $b->leadQuery($spec)?->whereNotNull('leads.customer_id')->toBase()->select('leads.customer_id'),
            ]);
        }, []);
    }

    private function listOf($value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map(fn ($v) => trim((string) $v), $value), fn ($v) => $v !== ''));
        }
        $value = trim((string) $value);

        return $value === '' ? [] : array_values(array_filter(array_map('trim', explode(',', $value)), fn ($v) => $v !== ''));
    }

    private function escapeLike(string $v): string
    {
        return addcslashes($v, '\\%_');
    }
}
