<?php

namespace Tests\Feature\Mobile;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\Forms\Adapters\Sistema\Records\VirtualFormRecord;
use App\Services\Mobile\Forms\FormRegistry;
use App\Services\Mobile\ModuleCatalog;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionClass;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;
use Throwable;
use UnitEnum;

/**
 * Prueba de humo de TODOS los módulos de la app móvil (config/mobile_modules y
 * config/mobile_forms) por HTTP: lectura, sync, esquema, catálogos, valores, alta
 * válida, alta vacía y permisos. Siembra al menos un registro de cada modelo que
 * usan los módulos con un generador basado en el esquema de la base (columnas,
 * llaves foráneas, casts del modelo), así detecta 500 en consultas (MySQL estricto,
 * ONLY_FULL_GROUP_BY) y columnas declaradas que no existen.
 *
 * Cada prueba junta todos los errores y falla al final con la lista completa.
 */
class MobileAllModulesSmokeTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/mobile/v1';

    /** Campos que nunca deben salir en esquemas ni valores. */
    private const FORBIDDEN_KEYS = ['cost', 'supplier_sku', 'curp', 'nss', 'password', 'password_hash', 'remember_token', 'token', 'api_token', 'access_token', 'refresh_token'];

    /**
     * Altas que no se pueden probar con el generador genérico: motivo.
     * (Las que sí se pueden se prueban con los datos generados del esquema +
     * los ajustes de createOverrides().)
     */
    private const CREATE_SKIPPED = [
    ];

    private array $failures = [];

    private int $checked = 0;

    private User $admin;

    /** @var array<string, string> tabla => clase de modelo */
    private array $tableModels = [];

    /** @var array<string, int|string> tabla => id de la fila base */
    private array $base = [];

    private array $building = [];

    private int $seq = 0;

    /** @var array<string, int|string> módulo => id del registro sembrado */
    private array $records = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Cientos de peticiones: sin el límite de 120/min de la API móvil.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        // Nada sale de la prueba: archivos, correos, HTTP ni colas.
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::fake((string) config('filesystems.default'));
        \Illuminate\Support\Facades\Mail::fake();
        \Illuminate\Support\Facades\Http::fake();
        \Illuminate\Support\Facades\Queue::fake();
        $this->admin = $this->staff('Administrador');
        $this->mapModels();
        $this->seedAll();
    }

    // ── Pruebas ─────────────────────────────────────────────────────────────

    public function test_lectura_y_sync_de_todos_los_modulos(): void
    {
        $catalog = app(ModuleCatalog::class);
        $h = $this->h($this->admin);

        $index = $this->getJson(self::BASE . '/modulos', $h);
        $this->check($index, 200, 'GET /modulos');
        $keys = collect($index->json('data'))->pluck('key')->all();

        foreach ($catalog->definitions() as $key => $def) {
            if (! in_array($key, $keys, true)) {
                $this->fail_("$key: no aparece en GET /modulos para el administrador");
            }
            $list = $this->getJson(self::BASE . "/modulos/$key", $h);
            if ($this->check($list, 200, "GET /modulos/$key")) {
                $this->assertRowShape($list->json('data.0'), "GET /modulos/$key data.0", true);
                if (! $list->json('data')) {
                    $this->fail_("GET /modulos/$key: lista vacía (el registro sembrado no cumple los filtros)");
                }
            }
            foreach (['Prueba', '1', 'zz%_'] as $search) {
                $this->check($this->getJson(self::BASE . "/modulos/$key?search=" . urlencode($search), $h), 200, "GET /modulos/$key?search=$search");
            }

            $id = $this->records[$key] ?? $list->json('data.0.id');
            if ($id !== null) {
                $show = $this->getJson(self::BASE . "/modulos/$key/$id", $h);
                if ($this->check($show, 200, "GET /modulos/$key/$id")) {
                    $this->assertRowShape($show->json('data'), "GET /modulos/$key/$id", false);
                    $this->assertNoForbidden($show->json('data.fields'), "GET /modulos/$key/$id fields", 'label');
                }
            }

            $sync = $this->getJson(self::BASE . "/modulos/$key/sync", $h);
            if ($this->check($sync, 200, "GET /modulos/$key/sync")) {
                foreach (['server_time', 'current_page', 'last_page', 'total'] as $m) {
                    if (! array_key_exists($m, (array) $sync->json('meta'))) {
                        $this->fail_("GET /modulos/$key/sync: falta meta.$m");
                    }
                }
                $first = $sync->json('data.0');
                if ($first) {
                    foreach (['id', 'version', 'row', 'detail'] as $k) {
                        if (! array_key_exists($k, $first)) {
                            $this->fail_("GET /modulos/$key/sync: falta data.0.$k");
                        }
                    }
                }
            }
            $this->check($this->getJson(self::BASE . "/modulos/$key/sync?desde=" . urlencode(now()->subDay()->toIso8601String()), $h), 200, "GET /modulos/$key/sync?desde");
            $ids = $this->getJson(self::BASE . "/modulos/$key/sync?ids=1", $h);
            if ($this->check($ids, 200, "GET /modulos/$key/sync?ids=1") && ! is_array($ids->json('ids'))) {
                $this->fail_("GET /modulos/$key/sync?ids=1: falta ids");
            }
        }

        // Módulos escribibles sin vista de lectura: su sync.
        foreach (app(FormRegistry::class)->definitions() as $key => $def) {
            if (! $catalog->find($key)) {
                $this->check($this->getJson(self::BASE . "/modulos/$key/sync", $h), 200, "GET /modulos/$key/sync (solo formulario)");
                $this->check($this->getJson(self::BASE . "/modulos/$key/sync?ids=1", $h), 200, "GET /modulos/$key/sync?ids=1 (solo formulario)");
            }
        }

        $this->report();
    }

    public function test_columnas_declaradas_existen(): void
    {
        foreach (app(ModuleCatalog::class)->definitions() as $key => $def) {
            $model = new $def['model']();
            if ($model instanceof VirtualFormRecord) {
                continue;
            }
            $where = "mobile_modules.$key";
            foreach ((array) ($def['where'] ?? []) as $w) {
                $this->assertColumn($model, $w[0], "$where.where");
            }
            foreach (array_merge((array) ($def['where_null'] ?? []), (array) ($def['where_not_null'] ?? [])) as $c) {
                $this->assertColumn($model, $c, "$where.where_null");
            }
            if (isset($def['order'][0])) {
                $this->assertColumn($model, $def['order'][0], "$where.order");
            }
            foreach ((array) ($def['search'] ?? []) as $path) {
                $this->assertPathColumn($model, $path, "$where.search");
            }
            foreach ((array) ($def['list'] ?? []) as $slot => $paths) {
                foreach ((array) $paths as $p) {
                    $this->assertReadable($model, $p, "$where.list.$slot");
                }
            }
            foreach ((array) ($def['fields'] ?? []) as $f) {
                $this->assertReadable($model, $f['key'], "$where.fields");
                if ($this->isForbiddenKey(Str::afterLast($f['key'], '.'), false) || in_array(Str::afterLast($f['key'], '.'), ['rfc', 'social_segurity_number', 'birth_date'], true) && $model instanceof User) {
                    $this->fail_("$where.fields: expone «{$f['key']}»");
                }
            }
            foreach ((array) ($def['with'] ?? []) as $rel) {
                $this->assertRelationPath($model, $rel, "$where.with");
            }
            foreach ((array) ($def['children'] ?? []) as $c) {
                if (! $this->isRelation($model, $c['relation'])) {
                    $this->fail_("$where.children: «{$c['relation']}» no es relación");
                    continue;
                }
                $related = $model->{$c['relation']}()->getRelated();
                foreach (['title', 'subtitle', 'amount'] as $slot) {
                    foreach ((array) ($c[$slot] ?? []) as $p) {
                        $this->assertReadable($related, $p, "$where.children.{$c['relation']}.$slot");
                    }
                }
                if (isset($c['order'][0])) {
                    $this->assertColumn($related, $c['order'][0], "$where.children.{$c['relation']}.order");
                }
            }
        }

        foreach (app(FormRegistry::class)->definitions() as $key => $def) {
            $this->eachField($def, function (array $field, string $path) use ($key) {
                $source = (array) ($field['source'] ?? []);
                if (($field['type'] ?? null) !== 'relation' || empty($source['model'])) {
                    return;
                }
                $m = new $source['model']();
                $where = "mobile_forms.$key.$path.source";
                foreach ((array) ($source['where'] ?? []) as $w) {
                    $this->assertColumn($m, $w[0], "$where.where");
                }
                foreach (array_merge((array) ($source['where_null'] ?? []), (array) ($source['where_not_null'] ?? [])) as $c) {
                    $this->assertColumn($m, $c, "$where.where_null");
                }
                foreach ((array) ($source['search'] ?? []) as $p) {
                    $this->assertPathColumn($m, $p, "$where.search");
                }
                if (isset($source['order'][0])) {
                    $this->assertColumn($m, $source['order'][0], "$where.order");
                }
                if (isset($source['value'])) {
                    $this->assertColumn($m, $source['value'], "$where.value");
                }
                $labels = is_string($source['label'] ?? null) && str_contains($source['label'], '{')
                    ? (preg_match_all('/\{([A-Za-z0-9_.]+)\}/', $source['label'], $mm) ? $mm[1] : [])
                    : (array) ($source['label'] ?? []);
                foreach (array_merge($labels, (array) ($source['subtitle'] ?? [])) as $p) {
                    $this->assertReadable($m, $p, "$where.label");
                }
                foreach ((array) ($source['with'] ?? []) as $rel) {
                    $this->assertRelationPath($m, $rel, "$where.with");
                }
            });
        }

        $this->report();
    }

    public function test_esquemas_catalogos_y_valores(): void
    {
        $registry = app(FormRegistry::class);
        $h = $this->h($this->admin);

        $forms = $this->getJson(self::BASE . '/formularios', $h);
        $this->check($forms, 200, 'GET /formularios');
        $listed = collect($forms->json('data'))->pluck('key')->all();

        foreach ($registry->definitions() as $key => $def) {
            if (! in_array($key, $listed, true)) {
                $this->fail_("$key: no aparece en GET /formularios para el administrador");
            }
            $res = $this->getJson(self::BASE . "/modulos/$key/esquema", $h);
            if (! $this->check($res, 200, "GET /modulos/$key/esquema")) {
                continue;
            }
            $schema = $res->json();
            foreach (['key', 'label', 'schema_version', 'online_only', 'admin_only', 'fields', 'create', 'update', 'delete', 'actions', 'permissions'] as $k) {
                if (! array_key_exists($k, $schema)) {
                    $this->fail_("esquema $key: falta $k");
                }
            }
            $this->assertSchemaFields((array) $schema['fields'], "esquema $key");
            foreach ((array) $schema['actions'] as $a) {
                $this->assertSchemaFields((array) ($a['fields'] ?? []), "esquema $key.acciones.{$a['key']}");
                foreach (['key', 'label', 'permission', 'offline', 'check_version'] as $k) {
                    if (! array_key_exists($k, $a)) {
                        $this->fail_("esquema $key.acciones.{$a['key']}: falta $k");
                    }
                }
            }

            $recordId = $this->records[$key] ?? null;

            // Catálogos de todos los relation / select (formulario, renglones y acciones).
            $this->eachField($def, function (array $field, string $path, ?array $siblings, ?string $action) use ($key, $def, $h, $recordId) {
                $type = $field['type'] ?? 'text';
                if (! in_array($type, ['relation', 'select', 'multiselect'], true)) {
                    return;
                }
                if ($type !== 'relation' && empty($field['source'])) {
                    return;
                }
                $query = [];
                $source = (array) ($field['source'] ?? []);
                if (! empty($source['filter_by_record']) && $recordId !== null) {
                    $query['record_id'] = $recordId;
                }
                foreach (\App\Services\Mobile\Forms\FieldDependencies::dependsOn($field) as $dep) {
                    $query['depends'][$dep] = (string) $this->dependValue($key, $def, $dep, $recordId);
                }
                foreach (['', 'Prueba', '1', 'zz%_'] as $q) {
                    $url = self::BASE . "/modulos/$key/catalogo/$path?" . http_build_query($query + ($q === '' ? [] : ['q' => $q]));
                    $res = $this->getJson($url, $h);
                    if ($this->check($res, 200, "GET catálogo $key/$path q=$q")) {
                        if (! is_array($res->json('data')) || ! is_array($res->json('meta'))) {
                            $this->fail_("catálogo $key/$path: forma incorrecta");
                        }
                        foreach ((array) $res->json('data') as $opt) {
                            if (! array_key_exists('value', $opt) || ! array_key_exists('label', $opt)) {
                                $this->fail_("catálogo $key/$path: opción sin value/label");
                                break;
                            }
                        }
                    }
                }
                // ids[] (etiqueta de un valor ya elegido)
                $this->check($this->getJson(self::BASE . "/modulos/$key/catalogo/$path?" . http_build_query(['ids' => [1, 2]] + $query), $h), 200, "GET catálogo $key/$path ids[]");
            });

            // Valores para editar.
            if ($recordId !== null && ($schema['update'] !== null || $schema['actions'])) {
                $vals = $this->getJson(self::BASE . "/modulos/$key/$recordId/valores", $h);
                if ($this->check($vals, 200, "GET /modulos/$key/$recordId/valores")) {
                    foreach (['values', 'version', 'actions'] as $k) {
                        if (! array_key_exists($k, (array) $vals->json())) {
                            $this->fail_("valores $key: falta $k");
                        }
                    }
                    foreach ((array) $vals->json('values') as $vk => $vv) {
                        $masked = is_array($vv) && array_keys($vv) === ['has_value'];
                        if (! $masked && ($this->isForbiddenKey((string) $vk, false) || ($key === 'users' && in_array($vk, ['rfc', 'social_segurity_number'], true)))) {
                            $this->fail_("valores $key: expone «{$vk}» sin enmascarar");
                        }
                    }
                }
            } elseif ($recordId === null && ($schema['update'] !== null || $schema['actions'])) {
                $this->fail_("$key: no hay registro sembrado para probar /valores");
            }
        }

        $this->report();
    }

    public function test_altas_validas_y_vacias(): void
    {
        $registry = app(FormRegistry::class);
        $h = $this->h($this->admin);
        $skippedReport = [];

        foreach ($registry->definitions() as $key => $def) {
            if (! $registry->operation($def, 'create')) {
                continue;
            }

            // Alta vacía → 422 (nunca 500).
            $empty = $this->postJson(self::BASE . "/modulos/$key", ['data' => (object) []], $this->h($this->admin));
            $this->check($empty, 422, "POST /modulos/$key (vacía)");

            if (isset(self::CREATE_SKIPPED[$key])) {
                $skippedReport[] = "$key: " . self::CREATE_SKIPPED[$key];
                continue;
            }

            $data = $this->buildPayload($key, $def, (array) ($def['fields'] ?? []), false);
            $data = array_replace($data, $this->createOverrides($key, $data));
            $files = $this->fileFields((array) ($def['fields'] ?? []));
            $res = $files
                ? $this->post(self::BASE . "/modulos/$key", ['payload' => json_encode(['data' => (object) $data, 'client_id' => (string) Str::uuid()]), 'files' => $files], $this->h($this->admin) + ['Accept' => 'application/json'])
                : $this->postJson(self::BASE . "/modulos/$key", ['data' => $data, 'client_id' => (string) Str::uuid()], $this->h($this->admin));
            if ($this->check($res, 201, "POST /modulos/$key (válida)", $data)) {
                foreach (['id', 'title', 'version', 'row', 'detail'] as $k) {
                    if (! array_key_exists($k, (array) $res->json('data'))) {
                        $this->fail_("POST /modulos/$key: falta data.$k");
                    }
                }
            }
        }

        if ($skippedReport) {
            fwrite(STDERR, "\nAltas no probadas:\n - " . implode("\n - ", $skippedReport) . "\n");
        }
        $this->report();
    }

    /**
     * Edición con los mismos valores de /valores (lo que hace la app al guardar sin
     * cambios) y cada acción con su diálogo generado: nunca 500. La edición sin
     * cambios debe dar 200 (o 422/409 si el registro sembrado no admite edición).
     */
    public function test_ediciones_y_acciones_nunca_500(): void
    {
        $registry = app(FormRegistry::class);

        foreach ($registry->definitions() as $key => $def) {
            $id = $this->records[$key] ?? null;
            if ($id === null) {
                continue;
            }
            if ($registry->operation($def, 'update')) {
                $vals = $this->getJson(self::BASE . "/modulos/$key/$id/valores", $this->h($this->admin));
                if ($this->check($vals, 200, "GET valores $key")) {
                    $data = array_filter((array) $vals->json('values'), fn ($v) => ! (is_array($v) && array_keys($v) === ['has_value']));
                    $res = $this->putJson(self::BASE . "/modulos/$key/$id", ['data' => (object) $data, 'base_version' => $vals->json('version')], $this->h($this->admin));
                    $this->checkNot500($res, "PUT /modulos/$key/$id (sin cambios)", $data);
                    if (getenv('SMOKE_DEBUG')) {
                        fwrite(STDERR, "PUT $key -> {$res->status()} " . Str::limit(json_encode($res->json('errors') ?? $res->json('message'), JSON_UNESCAPED_UNICODE), 300) . "\n");
                    }
                }
            }
            foreach ($registry->actions($def) as $a => $action) {
                $data = $this->buildPayload($key, $def, (array) ($action['fields'] ?? []), false, [$a]);
                $res = $this->postJson(self::BASE . "/modulos/$key/$id/acciones/$a", ['data' => (object) $data], $this->h($this->admin));
                $this->checkNot500($res, "POST /modulos/$key/$id/acciones/$a", $data);
            }
        }

        $this->report();
    }

    private function checkNot500($res, string $what, array $payload): void
    {
        $this->checked++;
        if ($res->status() >= 500 || ! in_array($res->status(), [200, 201, 404, 409, 422], true)) {
            $this->check($res, 200, $what, $payload);
        }
    }

    public function test_usuario_sin_permisos_recibe_403(): void
    {
        $nobody = $this->staff('Sin permisos ' . uniqid());
        $h = $this->h($nobody);
        $registry = app(FormRegistry::class);

        $this->check($this->getJson(self::BASE . '/modulos', $h), 200, 'GET /modulos (sin permisos)');
        if ($this->getJson(self::BASE . '/modulos', $h)->json('data')) {
            $this->fail_('GET /modulos (sin permisos): no debe listar nada');
        }
        if ($this->getJson(self::BASE . '/formularios', $h)->json('data')) {
            $this->fail_('GET /formularios (sin permisos): no debe listar nada');
        }

        foreach (app(ModuleCatalog::class)->definitions() as $key => $def) {
            $id = $this->records[$key] ?? 1;
            foreach (["/modulos/$key", "/modulos/$key/$id", "/modulos/$key/sync", "/modulos/$key/sync?ids=1"] as $url) {
                $this->check($this->getJson(self::BASE . $url, $h), 403, "GET $url (sin permisos)");
            }
        }
        foreach ($registry->definitions() as $key => $def) {
            $id = $this->records[$key] ?? 1;
            $this->check($this->getJson(self::BASE . "/modulos/$key/esquema", $h), 403, "GET esquema $key (sin permisos)");
            $this->check($this->getJson(self::BASE . "/modulos/$key/$id/valores", $h), 403, "GET valores $key (sin permisos)");
            $this->eachField($def, function (array $field, string $path) use ($key, $h) {
                if (($field['type'] ?? null) === 'relation') {
                    $this->check($this->getJson(self::BASE . "/modulos/$key/catalogo/$path", $h), 403, "GET catálogo $key/$path (sin permisos)");
                }
            });
            if ($registry->operation($def, 'create')) {
                $this->check($this->postJson(self::BASE . "/modulos/$key", ['data' => ['x' => 1]], $this->h($nobody)), 403, "POST $key (sin permisos)");
            }
            if ($registry->operation($def, 'update')) {
                $this->check($this->putJson(self::BASE . "/modulos/$key/$id", ['data' => ['x' => 1]], $this->h($nobody)), 403, "PUT $key (sin permisos)");
            }
            if ($registry->operation($def, 'delete')) {
                $this->check($this->deleteJson(self::BASE . "/modulos/$key/$id", [], $this->h($nobody)), 403, "DELETE $key (sin permisos)");
            }
            foreach (array_keys($registry->actions($def)) as $a) {
                $this->check($this->postJson(self::BASE . "/modulos/$key/$id/acciones/$a", ['data' => (object) []], $this->h($nobody)), 403, "acción $key.$a (sin permisos)");
            }
        }

        $this->report();
    }

    // ── Payload de alta ─────────────────────────────────────────────────────

    /** Datos de alta generados del esquema: cada campo con un valor plausible. */
    private function buildPayload(string $key, array $def, array $fields, bool $inLine, array $siblingsPath = [], array $parentData = []): array
    {
        $data = [];
        foreach ($fields as $f) {
            if (! is_array($f) || empty($f['key']) || ! empty($f['readonly_on_create']) || ! empty($f['hidden'])) {
                continue;
            }
            $value = $this->fieldValue($key, $def, $f, $siblingsPath, array_merge($parentData, $data));
            if ($value !== null) {
                $data[$f['key']] = $value;
            }
        }

        return $data;
    }

    private function fieldValue(string $key, array $def, array $f, array $parents, array $current): mixed
    {
        $type = $f['type'] ?? 'text';
        if (array_key_exists('default', $f) && $f['default'] !== null && $type !== 'lines') {
            return $f['default'];
        }
        $name = $f['key'];
        $max = isset($f['max']) && is_numeric($f['max']) ? (float) $f['max'] : null;
        $min = isset($f['min']) && is_numeric($f['min']) ? (float) $f['min'] : null;

        return match ($type) {
            'text', 'longtext' => $this->textValue($name, $max),
            'email'    => 'prueba' . (++$this->seq) . '@example.com',
            'phone'    => '55' . str_pad((string) (12345678 + ++$this->seq), 8, '0', STR_PAD_LEFT),
            'url'      => 'https://example.com/' . (++$this->seq),
            'number', 'money', 'percent' => $max !== null ? min($max, max($min ?? 1, 10)) : max($min ?? 1, 10),
            'integer'  => (int) ($max !== null ? min($max, max($min ?? 1, 2)) : max($min ?? 1, 2)),
            'date'     => now()->addDay()->toDateString(),
            'time'     => '10:30',
            'datetime' => now()->addDay()->toIso8601String(),
            'bool'     => true,
            'select'   => $f['options'][0]['value'] ?? null,
            'multiselect' => isset($f['options'][0]['value']) ? [$f['options'][0]['value']] : [],
            'relation' => $this->relationValue($key, $def, $f, $parents, $current),
            'lines'    => [$this->buildPayload($key, $def, (array) ($f['fields'] ?? []), true, array_merge($parents, [$name]), $current)],
            'color'    => '#336699',
            'tags'     => ['prueba'],
            'keyvalue' => [['key' => 'k', 'value' => 'v']],
            'secret'   => 'secreto-prueba-123',
            'signature' => 'data:image/png;base64,' . base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')),
            default    => null, // photo/photos/file: opcionales en la prueba
        };
    }

    /** Archivos de prueba para los campos photo/photos/file obligatorios (multipart). */
    private function fileFields(array $fields): array
    {
        $files = [];
        foreach ($fields as $f) {
            if (empty($f['required']) || ! in_array($f['type'] ?? null, ['photo', 'photos', 'file'], true)) {
                continue;
            }
            $file = \Illuminate\Http\UploadedFile::fake()->image('prueba.png', 10, 10);
            $files[$f['key']] = $f['type'] === 'photos' ? [$file] : $file;
        }

        return $files;
    }

    /** Texto plausible según el nombre del campo (solo letras: pasa las reglas de nombres). */
    private function textValue(string $name, ?float $max): string
    {
        $n = ++$this->seq;
        $alpha = '';
        for ($i = $n; $i > 0; $i = intdiv($i, 26)) {
            $alpha = chr(97 + $i % 26) . $alpha;
        }
        $v = match (true) {
            str_contains($name, 'url') || $name === 'website' => "https://example.com/p$n",
            $name === 'slug' => "prueba-$n",
            str_contains($name, 'rfc') => 'XAXX010101000',
            str_contains($name, 'postal') || str_contains($name, 'zip') => '06600',
            default => 'Prueba ' . ucfirst($alpha),
        };

        return mb_substr($v, 0, (int) min($max ?? 60, 60));
    }

    /** Primer valor del catálogo del campo (respetando dependencias). */
    private function relationValue(string $key, array $def, array $f, array $parents, array $current): mixed
    {
        $path = implode('.', array_merge($parents, [$f['key']]));
        $query = [];
        foreach (\App\Services\Mobile\Forms\FieldDependencies::dependsOn($f) as $dep) {
            $v = $current[$dep] ?? $this->dependValue($key, $def, $dep, null);
            $query['depends'][$dep] = is_scalar($v) ? (string) $v : '';
        }
        $res = $this->getJson(self::BASE . "/modulos/$key/catalogo/$path?" . http_build_query($query), $this->h($this->admin));
        $value = $res->status() === 200 ? $res->json('data.0.value') : null;
        if ($value === null) {
            return null;
        }

        return ! empty($f['multiple']) ? [$value] : $value;
    }

    /** Valor para depends[campo]: atributo del registro o del primer valor del campo hermano. */
    private function dependValue(string $key, array $def, string $dep, mixed $recordId): mixed
    {
        $registry = app(FormRegistry::class);
        $field = $registry->resolveField($def, $dep);
        if ($field) {
            if (in_array($field['type'] ?? null, ['select', 'multiselect'], true)) {
                return $field['options'][0]['value'] ?? '';
            }
            if (($field['type'] ?? null) === 'relation') {
                return $this->relationValue($key, $def, $field, [], []) ?? '1';
            }
        }
        if ($recordId !== null) {
            try {
                $record = $registry->findRecord($key, $def, $recordId, false, true);
                $v = $record->getAttribute($dep);

                return $v instanceof BackedEnum ? $v->value : (is_scalar($v) ? $v : '1');
            } catch (Throwable) {
            }
        }

        return '1';
    }

    /** Ajustes por módulo cuando el valor genérico no es válido para el panel. */
    private function createOverrides(string $key, array $data): array
    {
        switch ($key) {
            case 'warehouse-transfers':
                return ['to_warehouse_id' => $this->insertRow('warehouses', ['is_active' => 1])];
            case 'boms':
                $lines = $data['lines'] ?? [[]];
                $lines[0]['component_product_id'] = $this->insertRow('products');

                return ['lines' => $lines];
            case 'production-orders':
                // Producto con BOM vigente con componentes (regla del panel).
                $product = $this->insertRow('products');
                $bom = $this->insertRow('boms', ['product_id' => $product, 'is_active' => 1, 'version' => 1]);
                $this->insertRow('bom_lines', ['bom_id' => $bom, 'component_product_id' => $this->insertRow('products'), 'quantity' => 1]);

                return ['product_id' => $product];
            case 'users':
                return ['rfc' => 'GODE561231GR8', 'curp' => 'GODE561231HDFRRN09', 'social_segurity_number' => '12345678901'];
            case 'credentials':
                return ['payload' => json_encode(['host' => 'localhost', 'database' => 'x', 'username' => 'u', 'password' => 'p'])];
            case 'menu':
                $items = $data['items'] ?? [[]];
                $items[0]['parent_id'] = null; // id de un elemento del mismo menú (opcional)

                return ['items' => $items];
            case 'material-delivery-reports':
                // Partida del pedido elegido (la del catálogo dependiente).
                $item = $this->insertRow('sales_order_items', ['sales_order_id' => $data['sales_order_id'], 'quantity_ordered' => 10]);

                return ['items' => [['sales_order_item_id' => $item, 'quantity_delivered_in_event' => 1]]];
            case 'quotes':
                $items = $data['items'] ?? [[]];
                $items[0]['service_page_id'] = null;

                return ['items' => $items];
        }

        return [];
    }

    // ── Verificaciones ──────────────────────────────────────────────────────

    private function check($res, int $expected, string $what, ?array $payload = null): bool
    {
        $this->checked++;
        if ($res->status() === $expected) {
            return true;
        }
        $msg = "$what → {$res->status()} (esperado $expected)";
        if ($res->exception && $res->status() >= 500) {
            $e = $res->exception;
            $msg .= ': ' . get_class($e) . ': ' . Str::limit($e->getMessage(), 400) . ' @ ' . str_replace(base_path() . DIRECTORY_SEPARATOR, '', $e->getFile()) . ':' . $e->getLine();
        } else {
            $msg .= ': ' . Str::limit(json_encode($res->json('errors') ?? $res->json('message') ?? $res->getContent(), JSON_UNESCAPED_UNICODE), 500);
        }
        if ($payload !== null && $res->status() === 422) {
            $msg .= "\n      payload: " . Str::limit(json_encode($payload, JSON_UNESCAPED_UNICODE), 600);
        }
        $this->fail_($msg);

        return false;
    }

    private function assertRowShape(?array $row, string $what, bool $listOnly): void
    {
        if ($row === null) {
            return;
        }
        foreach (['id', 'title', 'subtitle', 'status', 'status_label', 'amount', 'date'] as $k) {
            if (! array_key_exists($k, $row)) {
                $this->fail_("$what: falta $k");
            }
        }
        if (! $listOnly) {
            foreach (['fields', 'children'] as $k) {
                if (! array_key_exists($k, $row)) {
                    $this->fail_("$what: falta $k");
                }
            }
        }
    }

    private function assertSchemaFields(array $fields, string $where): void
    {
        foreach ($fields as $f) {
            $k = $f['key'] ?? '?';
            if (! in_array($f['type'] ?? null, FormRegistry::FIELD_TYPES, true)) {
                $this->fail_("$where.$k: tipo inválido «" . ($f['type'] ?? 'null') . '»');
            }
            if (array_key_exists('source', $f) || array_key_exists('rules', $f) || array_key_exists('options_from', $f)) {
                $this->fail_("$where.$k: expone llaves internas");
            }
            // Sensibles: solo como secret / write_only (la app escribe, nunca lee). `cost` en
            // suppliers.price es el precio del proveedor (el propósito de la acción).
            $writeOnly = ($f['type'] ?? null) === 'secret' || ! empty($f['write_only']);
            if ($this->isForbiddenKey($k, true) && ! $writeOnly && $where !== 'esquema suppliers.acciones.price') {
                $this->fail_("$where.$k: campo sensible expuesto");
            }
            if (($f['type'] ?? null) === 'relation') {
                foreach (['multiple', 'depends_on', 'filter_by_record', 'target_module'] as $x) {
                    if (! array_key_exists($x, $f)) {
                        $this->fail_("$where.$k: falta $x");
                    }
                }
            }
            if (($f['type'] ?? null) === 'lines') {
                $this->assertSchemaFields((array) ($f['fields'] ?? []), "$where.$k");
            }
        }
    }

    private function isForbiddenKey(string $key, bool $schema, ?string $module = null): bool
    {
        $k = strtolower($key);
        if (in_array($k, self::FORBIDDEN_KEYS, true) || str_starts_with($k, 'encrypted_')) {
            // `password` es válido en el alta de usuarios si es secret (write-only).
            return ! ($schema && $k === 'password');
        }

        return false;
    }

    private function assertNoForbidden(?array $items, string $where, ?string $labelKey): void
    {
        foreach ((array) $items as $item) {
            $k = $labelKey ? (string) ($item[$labelKey] ?? '') : (string) $item;
            if ($labelKey === null && $this->isForbiddenKey($k, false)) {
                $this->fail_("$where: expone «{$k}»");
            }
            if ($labelKey !== null && preg_match('/\b(CURP|NSS|contraseña|password|token)\b/i', $k)) {
                $this->fail_("$where: expone «{$k}»");
            }
        }
    }

    private function assertColumn(Model $model, string $column, string $where): void
    {
        $this->checked++;
        $column = Str::afterLast($column, '.');
        if (! Schema::hasColumn($model->getTable(), $column)) {
            $this->fail_("$where: la columna «{$model->getTable()}.{$column}» no existe");
        }
    }

    private function assertPathColumn(Model $model, string $path, string $where): void
    {
        if (! str_contains($path, '.')) {
            $this->assertColumn($model, $path, $where);

            return;
        }
        $rel = Str::beforeLast($path, '.');
        $related = $this->relatedFor($model, $rel);
        if (! $related) {
            $this->fail_("$where: «{$rel}» no es relación de " . class_basename($model));

            return;
        }
        $this->assertColumn($related, Str::afterLast($path, '.'), $where);
    }

    /** Ruta legible: columna, accessor, atributo appended o relación(.ruta). */
    private function assertReadable(Model $model, string $path, string $where): void
    {
        $this->checked++;
        $parts = explode('.', $path);
        $current = $model;
        foreach ($parts as $i => $part) {
            if ($current instanceof VirtualFormRecord) {
                return;
            }
            $last = $i === count($parts) - 1;
            if ($this->isRelation($current, $part)) {
                $current = $current->{$part}()->getRelated();
                if ($last) {
                    return;
                }
                continue;
            }
            if (! $last) {
                $this->fail_("$where: «{$part}» (en $path) no es relación de " . class_basename($current));

                return;
            }
            $studly = Str::studly($part);
            $ok = Schema::hasColumn($current->getTable(), $part)
                || method_exists($current, "get{$studly}Attribute")
                || (method_exists($current, Str::camel($part)) && $this->returnsAttribute($current, Str::camel($part)))
                || array_key_exists($part, $current->getCasts());
            if (! $ok) {
                $this->fail_("$where: «{$path}» no es columna, accessor ni relación de " . class_basename($current) . " ({$current->getTable()})");
            }
        }
    }

    private function assertRelationPath(Model $model, string $path, string $where): void
    {
        $path = Str::before($path, ':');
        $current = $model;
        foreach (explode('.', $path) as $part) {
            if (! $this->isRelation($current, $part)) {
                $this->fail_("$where: «{$path}» no es relación de " . class_basename($current));

                return;
            }
            $current = $current->{$part}()->getRelated();
        }
    }

    private function relatedFor(Model $model, string $relPath): ?Model
    {
        $current = $model;
        foreach (explode('.', $relPath) as $part) {
            if (! $this->isRelation($current, $part)) {
                return null;
            }
            $current = $current->{$part}()->getRelated();
        }

        return $current;
    }

    private function isRelation(Model $model, string $method): bool
    {
        if (! method_exists($model, $method) || ! (new \ReflectionMethod($model, $method))->isPublic()) {
            return false;
        }
        if ((new \ReflectionMethod($model, $method))->getNumberOfRequiredParameters() > 0) {
            return false;
        }
        try {
            return $model->{$method}() instanceof Relation;
        } catch (Throwable) {
            return false;
        }
    }

    private function returnsAttribute(Model $model, string $method): bool
    {
        $type = (new \ReflectionMethod($model, $method))->getReturnType();

        return $type && str_contains((string) $type, 'Attribute');
    }

    /**
     * Recorre todos los campos (formulario, renglones y diálogos de acciones).
     * fn(field, path, siblings, action)
     */
    private function eachField(array $def, callable $fn): void
    {
        $walk = function (array $fields, string $prefix, ?string $action) use (&$walk, $fn) {
            foreach ($fields as $f) {
                if (! is_array($f) || empty($f['key'])) {
                    continue;
                }
                $path = $prefix . $f['key'];
                $fn($f, $path, $fields, $action);
                if (($f['type'] ?? null) === 'lines') {
                    $walk((array) ($f['fields'] ?? []), $path . '.', $action);
                }
            }
        };
        $walk((array) ($def['fields'] ?? []), '', null);
        foreach ((array) ($def['actions'] ?? []) as $a => $action) {
            if (is_array($action)) {
                $walk((array) ($action['fields'] ?? []), $a . '.', (string) $a);
            }
        }
    }

    private function fail_(string $msg): void
    {
        $this->failures[] = $msg;
    }

    private function report(): void
    {
        $failures = array_values(array_unique($this->failures));
        $this->failures = [];
        $this->assertGreaterThan(0, $this->checked);
        fwrite(STDERR, "\n[" . $this->name() . "] verificaciones: {$this->checked}\n");
        $this->assertSame([], $failures, count($failures) . " errores:\n - " . implode("\n - ", $failures));
    }

    // ── Usuarios ────────────────────────────────────────────────────────────

    private function staff(string $roleName, array $permissions = []): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $perm = Permission::firstOrCreate(['code' => "$module.$action"], ['name' => "$module $action", 'module' => $module, 'action' => $action]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'first_name' => 'Staff', 'last_name' => $roleName, 'position' => $roleName, 'phone' => '5555555555',
            'email' => 'staff-' . uniqid() . '@example.com', 'password' => 'secret-123',
            'status' => 'active', 'rfc' => 'XAXX' . random_int(100000, 999999) . 'AB1', 'role_id' => $role->id,
        ]);
    }

    private function h(User $user): array
    {
        static $tokens = [];
        $tokens[$user->id] ??= $user->createToken('test-device', ['mobile'])->plainTextToken;
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer ' . $tokens[$user->id], 'Idempotency-Key' => (string) Str::uuid()];
    }

    // ── Sembrado genérico ───────────────────────────────────────────────────

    private function mapModels(): void
    {
        foreach ((new Finder())->files()->in(app_path('Models'))->name('*.php') as $file) {
            $class = 'App\\Models\\' . str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (! class_exists($class)) {
                continue;
            }
            $ref = new ReflectionClass($class);
            if ($ref->isAbstract() || ! $ref->isSubclassOf(Model::class)) {
                continue;
            }
            try {
                $table = (new $class())->getTable();
            } catch (Throwable) {
                continue;
            }
            $this->tableModels[$table] ??= $class;
        }
    }

    private function seedAll(): void
    {
        $this->base['users'] = $this->admin->id;
        $this->base['roles'] = $this->admin->role_id;

        Schema::disableForeignKeyConstraints();
        try {
            $defs = [];
            foreach (app(ModuleCatalog::class)->definitions() as $key => $def) {
                $defs[$key] = $def;
            }
            foreach (app(FormRegistry::class)->definitions() as $key => $def) {
                $defs[$key] ??= ['model' => $def['model']];
            }
            foreach ($defs as $key => $def) {
                $model = new $def['model']();
                if ($model instanceof VirtualFormRecord) {
                    $this->records[$key] = array_key_first($model::forms());
                    continue;
                }
                if (! Schema::hasTable($model->getTable())) {
                    continue;
                }
                $this->records[$key] = $this->seedModuleRecord($key, $model, $def);
            }

            // Una fila de cada tabla a la que apunta un catálogo de formulario.
            foreach (app(FormRegistry::class)->definitions() as $key => $def) {
                $this->eachField($def, function (array $field) {
                    $m = $field['source']['model'] ?? null;
                    if ($m && class_exists($m)) {
                        $table = (new $m())->getTable();
                        if (Schema::hasTable($table)) {
                            $row = $this->insertRow($table, $this->sourceOverrides(new $m(), (array) $field['source']));
                            unset($row);
                        }
                    }
                });
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function sourceOverrides(Model $model, array $source): array
    {
        $o = [];
        foreach ((array) ($source['where'] ?? []) as $w) {
            $o += $this->whereOverride($model->getTable(), $w);
        }
        foreach ((array) ($source['where_null'] ?? []) as $c) {
            $o[$c] = null;
        }

        return $o;
    }

    /** Fila del módulo que cumple sus filtros fijos, con hijos y relaciones `has`. */
    private function seedModuleRecord(string $key, Model $model, array $def): mixed
    {
        $table = $model->getTable();
        $overrides = [];
        foreach ((array) ($def['where'] ?? []) as $w) {
            $overrides += $this->whereOverride($table, $w);
        }
        foreach ((array) ($def['where_null'] ?? []) as $c) {
            $overrides[$c] = null;
        }
        $statusCol = $def['list']['status'] ?? null;
        if (is_string($statusCol) && ! str_contains($statusCol, '.') && ! array_key_exists($statusCol, $overrides)
            && ! empty($def['status_labels']) && Schema::hasColumn($table, $statusCol) && ! isset($model->getCasts()[$statusCol])) {
            $col = $this->columns($table)[$statusCol] ?? null;
            if ($col && in_array($col['type_name'], ['varchar', 'char', 'enum'], true)) {
                $first = (string) array_key_first($def['status_labels']);
                if ($col['type_name'] !== 'enum' || str_contains($col['type'], "'$first'")) {
                    $overrides[$statusCol] = $first;
                }
            }
        }

        $id = $this->insertRow($table, $overrides, true);
        $record = $model->newQuery()->withoutGlobalScopes()->find($id) ?? $model->newInstance()->forceFill([$model->getKeyName() => $id]);
        $record->exists = true;

        $relations = array_merge((array) ($def['has'] ?? []), array_column((array) ($def['children'] ?? []), 'relation'));
        foreach ($relations as $rel) {
            $this->seedRelation($record, $rel);
        }

        return $id;
    }

    private function whereOverride(string $table, array $w): array
    {
        [$col, $op, $val] = count($w) === 2 ? [$w[0], '=', $w[1]] : $w;
        $col = Str::afterLast($col, '.');
        $op = strtolower((string) $op);
        if ($op === '=' || $op === 'in') {
            $v = is_array($val) ? reset($val) : $val;

            return [$col => $v instanceof BackedEnum ? $v->value : (is_bool($v) ? (int) $v : $v)];
        }
        if (in_array($op, ['!=', '<>', 'not in'], true)) {
            if ($val === null) {
                return []; // se llena con valor por defecto (no nulo)
            }
            $bad = array_map(fn ($v) => $v instanceof BackedEnum ? (string) $v->value : (string) $v, (array) $val);
            $col_ = $this->columns($table)[$col] ?? null;
            if ($col_ && $col_['type_name'] === 'enum' && preg_match_all("/'([^']*)'/", $col_['type'], $m)) {
                foreach ($m[1] as $opt) {
                    if (! in_array($opt, $bad, true)) {
                        return [$col => $opt];
                    }
                }
            }
            if ($col_ && in_array($col_['type_name'], ['tinyint', 'int', 'bigint', 'smallint'], true)) {
                return [$col => in_array('1', $bad, true) ? 0 : 1];
            }

            return [$col => 'otro'];
        }
        if (in_array($op, ['>', '>='], true)) {
            return [$col => is_numeric($val) ? $val + 1 : now()->addDay()->toDateTimeString()];
        }
        if (in_array($op, ['<', '<='], true)) {
            return [$col => is_numeric($val) ? $val - 1 : now()->subDay()->toDateTimeString()];
        }

        return [];
    }

    private function seedRelation(Model $record, string $relation): void
    {
        if (! $this->isRelation($record, $relation)) {
            return;
        }
        $rel = $record->{$relation}();
        try {
            if ($rel instanceof MorphOneOrMany) {
                $this->insertRow($rel->getRelated()->getTable(), [
                    $rel->getForeignKeyName() => $record->getKey(),
                    $rel->getMorphType() => $rel->getMorphClass(),
                ], true);
            } elseif ($rel instanceof HasOneOrMany) {
                $this->insertRow($rel->getRelated()->getTable(), [$rel->getForeignKeyName() => $rel->getParentKey()], true);
            } elseif ($rel instanceof BelongsToMany) {
                $relatedId = $this->ensureBase($rel->getRelated()->getTable());
                $this->insertRow($rel->getTable(), [
                    $rel->getForeignPivotKeyName() => $record->getKey(),
                    $rel->getRelatedPivotKeyName() => $relatedId,
                ], true);
            } elseif ($rel instanceof BelongsTo) {
                // ya se llenan las llaves foráneas
            }
        } catch (Throwable $e) {
            $this->fail_('sembrado: ' . class_basename($record) . "::$relation: " . Str::limit($e->getMessage(), 300));
        }
    }

    private function ensureBase(string $table): mixed
    {
        if (array_key_exists($table, $this->base)) {
            return $this->base[$table];
        }
        $existing = DB::table($table)->first();
        if ($existing && isset($existing->id)) {
            return $this->base[$table] = $existing->id;
        }

        return $this->base[$table] = $this->insertRow($table);
    }

    private array $columnCache = [];

    private function columns(string $table): array
    {
        if (! isset($this->columnCache[$table])) {
            $this->columnCache[$table] = collect(Schema::getColumns($table))->keyBy('name')->all();
        }

        return $this->columnCache[$table];
    }

    /** Inserta una fila con todas las columnas llenas (FK a filas base) y devuelve su id. */
    private function insertRow(string $table, array $overrides = [], bool $fillNullable = true, bool $freshFks = false): mixed
    {
        if (isset($this->building[$table])) {
            return null;
        }
        $this->building[$table] = true;
        try {
            $columns = $this->columns($table);
            $fks = [];
            $fkCols = [];
            foreach (Schema::getForeignKeys($table) as $fk) {
                if (count($fk['columns']) === 1) {
                    $fks[$fk['columns'][0]] = $fk['foreign_table'];
                    $fkCols[$fk['columns'][0]] = $fk['foreign_columns'][0] ?? 'id';
                }
            }
            $uniques = [];
            foreach (Schema::getIndexes($table) as $idx) {
                if ($idx['unique'] && ! $idx['primary']) {
                    foreach ($idx['columns'] as $c) {
                        $uniques[$c] = true;
                    }
                }
            }
            $modelClass = $this->tableModels[$table] ?? null;
            $model = $modelClass ? new $modelClass() : null;
            $casts = $model ? $model->getCasts() : [];

            $row = [];
            foreach ($columns as $name => $col) {
                if (array_key_exists($name, $overrides)) {
                    $row[$name] = $overrides[$name];
                    continue;
                }
                if ($col['auto_increment'] || $name === 'deleted_at') {
                    continue;
                }
                $value = $this->columnValue($table, $name, $col, $fks[$name] ?? null, isset($uniques[$name]), $casts[$name] ?? null, $columns, $fillNullable, $freshFks);
                // Llave foránea a una columna que no es `id` (p. ej. visitor_uuid): su valor real.
                if (isset($fks[$name]) && ($fkCols[$name] ?? 'id') !== 'id' && $value !== null && $value !== '__skip__') {
                    $value = DB::table($fks[$name])->where('id', $value)->value($fkCols[$name]);
                }
                if ($value === '__skip__') {
                    continue;
                }
                $row[$name] = $value;
            }

            $pk = 'id';
            if (isset($columns['id']) && ! $columns['id']['auto_increment'] && ! isset($row['id'])) {
                $row['id'] = str_contains($columns['id']['type_name'], 'char') ? (string) Str::uuid() : random_int(100000, 999999);
            }
            if (isset($columns['id'])) {
                if (isset($row['id'])) {
                    DB::table($table)->insert($row);

                    return $row['id'];
                }

                return DB::table($table)->insertGetId($row);
            }
            DB::table($table)->insert($row);

            return null;
        } catch (Throwable $e) {
            if (! $freshFks && str_contains($e->getMessage(), '1062')) {
                unset($this->building[$table]);

                return $this->insertRow($table, $overrides, $fillNullable, true);
            }
            $this->fail_("sembrado de $table: " . Str::limit($e->getMessage(), 400));

            return null;
        } finally {
            unset($this->building[$table]);
        }
    }

    private function columnValue(string $table, string $name, array $col, ?string $fkTable, bool $unique, mixed $cast, array $columns, bool $fillNullable, bool $freshFks = false): mixed
    {
        $nullable = $col['nullable'];
        $type = strtolower($col['type_name']);
        $hasDefault = $col['default'] !== null;
        $n = ++$this->seq;

        // Polimórficas: se dejan vacías si se puede.
        if (str_ends_with($name, '_type') && isset($columns[Str::beforeLast($name, '_type') . '_id'])) {
            return $nullable ? null : ($this->tableModels['customers'] ?? 'App\\Models\\Customer');
        }
        if (str_ends_with($name, '_id') && isset($columns[Str::beforeLast($name, '_id') . '_type'])) {
            return $nullable ? null : ($freshFks ? $this->insertRow('customers') : $this->ensureBase('customers'));
        }

        if ($fkTable) {
            if ($fkTable === $table) {
                return $nullable ? null : 1;
            }
            if (isset($this->building[$fkTable])) {
                return $nullable ? null : 1;
            }

            return ($freshFks ? $this->insertRow($fkTable) : $this->ensureBase($fkTable)) ?? ($nullable ? null : 1);
        }

        if (in_array($name, ['created_at', 'updated_at'], true)) {
            return now()->toDateTimeString();
        }
        if ($nullable && ! $fillNullable) {
            return '__skip__';
        }
        if ($hasDefault && ! $nullable && ! in_array($name, ['status'], true)) {
            return '__skip__';
        }

        // Casts del modelo
        if (is_string($cast)) {
            $c = Str::before($cast, ':');
            if (enum_exists($cast)) {
                $case = $cast::cases()[0];

                return $case instanceof BackedEnum ? $case->value : $case->name;
            }
            if (in_array($c, ['array', 'json', 'collection', 'object', 'Illuminate\Database\Eloquent\Casts\AsArrayObject', 'Illuminate\Database\Eloquent\Casts\AsCollection'], true)) {
                return '[]';
            }
            if ($c === 'encrypted') {
                return Crypt::encryptString(str_contains($cast, 'array') || str_contains($cast, 'collection') || str_contains($cast, 'object') ? '[]' : 'secreto');
            }
            if (in_array($c, ['boolean', 'bool'], true)) {
                return 1;
            }
        }

        if ($nullable && $hasDefault) {
            return '__skip__';
        }

        if (str_ends_with($name, '_id') && $type !== 'varchar') {
            $guess = Str::plural(Str::beforeLast($name, '_id'));
            if (Schema::hasTable($guess) && ! isset($this->building[$guess])) {
                return $this->ensureBase($guess);
            }

            return $nullable ? null : 1;
        }
        if (str_starts_with($name, 'encrypted_')) {
            return Crypt::encryptString('secreto');
        }

        if ($type === 'enum' && preg_match("/'([^']*)'/", $col['type'], $m)) {
            return $m[1];
        }
        if (in_array($type, ['tinyint'], true) && str_contains($col['type'], '(1)')) {
            return 1;
        }
        if (in_array($type, ['tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint'], true)) {
            return $unique ? $n : (preg_match('/(order|position|sort)/', $name) ? 1 : 2);
        }
        if (in_array($type, ['decimal', 'double', 'float'], true)) {
            if (preg_match('/\((\d+),(\d+)\)/', $col['type'], $m) && ((int) $m[1] - (int) $m[2]) < 3) {
                return 1;
            }

            return preg_match('/rate|percent/', $name) ? 1 : 100;
        }
        if ($type === 'date') {
            return now()->toDateString();
        }
        if (in_array($type, ['datetime', 'timestamp'], true)) {
            return now()->toDateTimeString();
        }
        if ($type === 'time') {
            return '10:00:00';
        }
        if ($type === 'year') {
            return (int) now()->format('Y');
        }
        if ($type === 'json') {
            return '[]';
        }
        if (in_array($type, ['blob', 'longblob', 'binary', 'varbinary'], true)) {
            return 'x';
        }

        // Texto
        $len = preg_match('/\((\d+)\)/', $col['type'], $m) ? (int) $m[1] : 255;
        $value = match (true) {
            str_contains($name, 'email') => "prueba$n@example.com",
            str_contains($name, 'phone') || str_contains($name, 'telefono') || str_contains($name, 'whatsapp') => '55' . str_pad((string) $n, 8, '0', STR_PAD_LEFT),
            $name === 'rfc' => 'XAXX0101' . str_pad((string) ($n % 100000), 5, '0', STR_PAD_LEFT),
            $name === 'currency' => 'MXN',
            str_contains($name, 'color') => '#336699',
            str_contains($name, 'url') || $name === 'website' => "https://example.com/$n",
            $name === 'uuid' || $len === 36 => (string) Str::uuid(),
            $name === 'locale' => 'es',
            default => "P$n Prueba $name",
        };

        return mb_substr($value, 0, $len);
    }
}
