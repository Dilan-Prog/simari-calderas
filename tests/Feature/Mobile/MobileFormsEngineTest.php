<?php

namespace Tests\Feature\Mobile;

use App\Models\MobileIdempotencyKey;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SystemLog;
use App\Models\User;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\FormDefinitionValidator;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Motor genérico de escrituras de la app móvil (docs/api-movil-escrituras.md):
 * esquema, catálogo, valores, alta/edición/borrado/acciones, versión (409),
 * permisos, idempotencia, `local:`, multipart, sync y mobile:forms-check.
 *
 * Usa una definición de prueba sobre Supplier registrada con config()->set.
 */
class MobileFormsEngineTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/mobile/v1';

    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('test_forms.statuses', ['active' => 'Activo', 'inactive' => 'Inactivo']);
        config()->set('mobile_forms', ['prueba' => [
            'suppliers' => [
                'adapter' => FakeSupplierAdapter::class,
                'fields'  => [
                    ['key' => 'company_name', 'label' => 'Empresa', 'type' => 'text', 'required' => true, 'max' => 255],
                    ['key' => 'contact_name', 'label' => 'Contacto', 'type' => 'text'],
                    ['key' => 'email', 'label' => 'Correo', 'type' => 'email'],
                    ['key' => 'status', 'label' => 'Estatus', 'type' => 'select', 'options_from' => 'test_forms.statuses', 'default' => 'active'],
                    ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'section' => 'Otros'],
                    ['key' => 'logo', 'label' => 'Logo', 'type' => 'photo'],
                    ['key' => 'parent_id', 'label' => 'Proveedor padre', 'type' => 'relation',
                     'source' => ['model' => Supplier::class, 'label' => 'company_name', 'subtitle' => 'contact_name',
                                  'search' => ['company_name', 'contact_name'], 'where' => [['status', '=', 'active']]]],
                    ['key' => 'items', 'label' => 'Partidas', 'type' => 'lines', 'fields' => [
                        ['key' => 'supplier_id', 'label' => 'Proveedor', 'type' => 'relation',
                         'source' => ['callback' => [FakeSupplierAdapter::class, 'catalog']]],
                        ['key' => 'qty', 'label' => 'Cantidad', 'type' => 'integer'],
                    ]],
                ],
                'create'  => ['offline' => 'full'],
                'update'  => ['offline' => 'validate'],
                'delete'  => ['offline' => 'online', 'confirm' => '¿Eliminar?'],
                'actions' => [
                    'deactivate' => ['label' => 'Desactivar', 'offline' => 'validate', 'visible_when' => ['status' => ['active']]],
                    'explode'    => ['label' => 'Falla', 'offline' => 'full', 'permission' => 'delete'],
                ],
            ],
            'settings' => [ // configuración sensible: solo admin
                'adapter'    => FakeSupplierAdapter::class,
                'model'      => Supplier::class,
                'admin_only' => true,
                'fields'     => [['key' => 'company_name', 'label' => 'Empresa', 'type' => 'text']],
                'update'     => ['offline' => 'online'],
            ],
        ]]);
    }

    // ── Utilidades ──────────────────────────────────────────────────────────

    private function staff(string $roleName = 'Compras', array $permissions = []): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $perm = Permission::firstOrCreate(
                ['code' => "$module.$action"],
                ['name' => "$module $action", 'module' => $module, 'action' => $action]
            );
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'first_name' => 'Staff', 'last_name' => 'Movil', 'position' => $roleName, 'phone' => '5555555555',
            'email' => 'staff-' . uniqid() . '@example.com', 'password' => 'secret-123',
            'status' => 'active', 'rfc' => 'XAXX' . random_int(100000, 999999) . 'AB1', 'role_id' => $role->id,
        ]);
    }

    private function full(): User
    {
        return $this->staff('Compras', [['suppliers', 'view'], ['suppliers', 'create'], ['suppliers', 'edit'], ['suppliers', 'delete']]);
    }

    private function h(User $user, ?string $key = null, array $extra = []): array
    {
        // El guard de Sanctum guarda el usuario entre peticiones de la misma prueba.
        $this->app["auth"]->forgetGuards();
        $this->tokens[$user->id] ??= $user->createToken('test-device', ['mobile'])->plainTextToken;

        return array_merge(['Authorization' => 'Bearer ' . $this->tokens[$user->id], 'Idempotency-Key' => $key ?? 'k-' . uniqid('', true)], $extra);
    }

    private function supplier(array $over = []): Supplier
    {
        return Supplier::create(array_merge([
            'company_name' => 'Calderas del Norte', 'contact_name' => 'Ana Ruiz', 'email' => 'ana@example.com', 'status' => 'active',
        ], $over));
    }

    // ── Esquema y lista de formularios ──────────────────────────────────────

    public function test_formularios_lists_writable_modules_for_the_user(): void
    {
        $user = $this->staff('Compras', [['suppliers', 'view'], ['suppliers', 'create']]);

        $res = $this->getJson(self::BASE . '/formularios', $this->h($user))->assertOk();
        $this->assertSame(['suppliers'], array_column($res->json('data'), 'key'), 'settings es admin_only');
        $res->assertJsonPath('data.0.create', true)
            ->assertJsonPath('data.0.update', false)
            ->assertJsonPath('data.0.delete', false)
            ->assertJsonPath('data.0.actions', [])
            ->assertJsonPath('data.0.label', 'Proveedores');
        $this->assertNotEmpty($res->json('data.0.schema_version'));

        $admin = $this->staff('Administrador');
        $keys = array_column($this->getJson(self::BASE . '/formularios', $this->h($admin))->json('data'), 'key');
        $this->assertEqualsCanonicalizing(['suppliers', 'settings'], $keys);
    }

    public function test_schema_resolves_options_and_hides_relation_source(): void
    {
        $user = $this->staff('Compras', [['suppliers', 'view'], ['suppliers', 'edit']]);
        $res = $this->getJson(self::BASE . '/modulos/suppliers/esquema', $this->h($user))->assertOk();

        $fields = collect($res->json('fields'))->keyBy('key');
        $this->assertSame([['value' => 'active', 'label' => 'Activo'], ['value' => 'inactive', 'label' => 'Inactivo']], $fields['status']['options']);
        $this->assertArrayNotHasKey('options_from', $fields['status']);
        $this->assertSame('relation', $fields['parent_id']['type']);
        $this->assertArrayNotHasKey('source', $fields['parent_id']);
        $this->assertArrayNotHasKey('source', $fields['items']['fields'][0]);
        $this->assertStringNotContainsString('App\\\\Models', $res->getContent());

        $res->assertJsonPath('key', 'suppliers')
            ->assertJsonPath('create.offline', 'full')
            ->assertJsonPath('update.offline', 'validate')
            ->assertJsonPath('delete.confirm', '¿Eliminar?')
            ->assertJsonPath('actions.0.key', 'deactivate')
            ->assertJsonPath('actions.0.visible_when', ['status' => ['active']])
            ->assertJsonPath('permissions.create', false)
            ->assertJsonPath('permissions.edit', true)
            ->assertJsonPath('permissions.actions.deactivate', true)
            ->assertJsonPath('permissions.actions.explode', false);

        // schema_version estable entre peticiones y usuarios
        $admin = $this->staff('Administrador');
        $this->assertSame($res->json('schema_version'), $this->getJson(self::BASE . '/modulos/suppliers/esquema', $this->h($admin))->json('schema_version'));
    }

    public function test_schema_requires_view_and_admin_only(): void
    {
        $this->getJson(self::BASE . '/modulos/suppliers/esquema', $this->h($this->staff('Tecnico', [['service-reports', 'view']])))->assertForbidden();
        $this->getJson(self::BASE . '/modulos/no-existe/esquema', $this->h($this->staff('Administrador')))->assertNotFound();
        $this->getJson(self::BASE . '/modulos/settings/esquema', $this->h($this->staff('Compras', [['settings', 'view'], ['settings', 'edit']])))->assertForbidden();
        $this->getJson(self::BASE . '/modulos/settings/esquema', $this->h($this->staff('Administrador')))->assertOk();
    }

    // ── Catálogo ────────────────────────────────────────────────────────────

    public function test_catalog_of_relation_field_with_search_and_ids(): void
    {
        $user = $this->staff('Compras', [['suppliers', 'view']]);
        $a = $this->supplier(['company_name' => 'Alfa Químicos']);
        $b = $this->supplier(['company_name' => 'Beta Calderas', 'contact_name' => 'Luis']);
        $c = $this->supplier(['company_name' => 'Gamma Inactivo', 'status' => 'inactive']);
        $h = $this->h($user);

        $res = $this->getJson(self::BASE . '/modulos/suppliers/catalogo/parent_id', $h)->assertOk();
        $this->assertSame(['Alfa Químicos', 'Beta Calderas'], array_column($res->json('data'), 'label'), 'respeta where y order');
        $res->assertJsonPath('meta.current_page', 1)->assertJsonPath('meta.last_page', 1)->assertJsonPath('data.1.subtitle', 'Luis');

        $this->getJson(self::BASE . '/modulos/suppliers/catalogo/parent_id?q=beta', $h)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.value', $b->id);

        // ids[] resuelve etiquetas aunque ya no cumplan el where
        $this->getJson(self::BASE . "/modulos/suppliers/catalogo/parent_id?ids[]={$c->id}", $h)
            ->assertOk()->assertJsonPath('data.0.label', 'Gamma Inactivo');

        // subcampo de lines con callback, y select con options_from
        $this->getJson(self::BASE . '/modulos/suppliers/catalogo/items.supplier_id?q=uno', $h)
            ->assertOk()->assertJsonPath('data', [['value' => 1, 'label' => 'Especial uno', 'subtitle' => null]]);
        $this->getJson(self::BASE . '/modulos/suppliers/catalogo/status?q=inac', $h)
            ->assertOk()->assertJsonPath('data.0.value', 'inactive');

        $this->getJson(self::BASE . '/modulos/suppliers/catalogo/no_existe', $h)->assertNotFound();
        $this->getJson(self::BASE . '/modulos/suppliers/catalogo/email', $h)->assertNotFound();
        $this->getJson(self::BASE . '/modulos/suppliers/catalogo/parent_id', $this->h($this->staff('Tecnico', [['service-reports', 'view']])))->assertForbidden();
        unset($a);
    }

    // ── Valores ─────────────────────────────────────────────────────────────

    public function test_values_with_version_and_enabled_actions(): void
    {
        $user = $this->full();
        $s = $this->supplier();

        $res = $this->getJson(self::BASE . "/modulos/suppliers/{$s->id}/valores", $this->h($user))->assertOk();
        $res->assertJsonPath('values.company_name', 'Calderas del Norte')
            ->assertJsonPath('values.status', 'active')
            ->assertJsonPath('version', $s->fresh()->updated_at->toIso8601String())
            ->assertJsonPath('actions', [['key' => 'deactivate', 'enabled' => true], ['key' => 'explode', 'enabled' => true]]);

        $s->update(['status' => 'inactive']);
        $this->getJson(self::BASE . "/modulos/suppliers/{$s->id}/valores", $this->h($user))
            ->assertJsonPath('actions.0', ['key' => 'deactivate', 'enabled' => false]);

        $this->getJson(self::BASE . "/modulos/suppliers/{$s->id}/valores", $this->h($this->staff('Lector', [['suppliers', 'view']])))->assertForbidden();
        $this->getJson(self::BASE . '/modulos/suppliers/999999/valores', $this->h($user))->assertNotFound();
    }

    // ── Escrituras ──────────────────────────────────────────────────────────

    public function test_create_returns_row_detail_and_logs(): void
    {
        $user = $this->full();
        $occurred = Carbon::now()->subHour()->startOfSecond();

        $res = $this->postJson(self::BASE . '/modulos/suppliers', [
            'data' => ['company_name' => 'Nuevo Proveedor', 'contact_name' => 'Rosa', 'status' => 'active', 'items' => [['supplier_id' => 1, 'qty' => 2]]],
            'occurred_at' => $occurred->toIso8601String(),
            'client_id'   => 'a3f1c2d4-0000-4000-8000-000000000001',
        ], $this->h($user, 'alta-1', ['X-Queued' => '1']))->assertCreated();

        $id = $res->json('data.id');
        $res->assertJsonPath('data.title', 'Nuevo Proveedor')
            ->assertJsonPath('data.row.subtitle', 'Rosa')
            ->assertJsonPath('data.row.status_label', 'Activo')
            ->assertJsonPath('data.detail.title', 'Nuevo Proveedor')
            ->assertJsonPath('warnings', ['Revisa el RFC.']);
        $this->assertNotNull($res->json('data.version'));
        $this->assertDatabaseHas('suppliers', ['id' => $id, 'company_name' => 'Nuevo Proveedor', 'notes' => 'occurred=' . $occurred->toIso8601String()]);

        $log = SystemLog::where('entity_type', 'mobile_write')->sole();
        $this->assertSame('create', $log->action);
        $this->assertSame($id, $log->entity_id);
        $this->assertSame($user->id, $log->performed_by_user_id);
        $this->assertSame('alta-1', $log->new_value['idempotency_key']);
        $this->assertTrue($log->new_value['queued']);
        $this->assertArrayNotHasKey('data', $log->new_value);
    }

    public function test_create_validation_and_future_occurred_at(): void
    {
        $user = $this->full();

        $this->postJson(self::BASE . '/modulos/suppliers', ['data' => ['contact_name' => 'Sin empresa']], $this->h($user))
            ->assertStatus(422)->assertJsonValidationErrors('company_name');
        $this->postJson(self::BASE . '/modulos/suppliers', ['data' => ['company_name' => 'X', 'status' => 'otro']], $this->h($user))
            ->assertStatus(422)->assertJsonValidationErrors('status');

        // occurred_at a 1 día en el futuro → se usa now()
        $this->postJson(self::BASE . '/modulos/suppliers', [
            'data' => ['company_name' => 'Futuro'], 'occurred_at' => now()->addDay()->toIso8601String(),
        ], $this->h($user))->assertCreated();
        $notes = Supplier::where('company_name', 'Futuro')->value('notes');
        $this->assertLessThanOrEqual(5, abs(Carbon::parse(substr($notes, 9))->diffInSeconds(now())));
    }

    public function test_local_references_are_rejected(): void
    {
        $this->postJson(self::BASE . '/modulos/suppliers', [
            'data' => ['company_name' => 'Hijo', 'items' => [['supplier_id' => 'local:abc-123', 'qty' => 1]]],
        ], $this->h($this->full()))->assertStatus(422)->assertJsonValidationErrors('items.0.supplier_id');

        $this->assertDatabaseMissing('suppliers', ['company_name' => 'Hijo']);
    }

    public function test_update_with_version_check_and_conflict(): void
    {
        $user = $this->full();
        $s = $this->supplier();
        $version = $s->updated_at->toIso8601String();

        $this->putJson(self::BASE . "/modulos/suppliers/{$s->id}", ['data' => ['company_name' => 'Renombrado', 'email' => 'nuevo@example.com'], 'base_version' => $version], $this->h($user))
            ->assertOk()
            ->assertJsonPath('data.title', 'Renombrado')
            ->assertJsonPath('data.id', $s->id);
        $this->assertSame('Renombrado', $s->fresh()->company_name);

        // Alguien cambia el registro en el panel → la versión vieja choca
        $this->travel(5)->seconds();
        $s->refresh()->update(['contact_name' => 'Cambiado en el panel']);

        $res = $this->putJson(self::BASE . "/modulos/suppliers/{$s->id}", ['data' => ['company_name' => 'Otra vez'], 'base_version' => $version], $this->h($user))
            ->assertStatus(409);
        $res->assertJsonPath('conflict.server_values.contact_name', 'Cambiado en el panel')
            ->assertJsonPath('conflict.server_version', $s->fresh()->updated_at->toIso8601String());
        $this->assertSame('Renombrado', $s->fresh()->company_name);

        // Misma versión en otra zona horaria (mismo instante) → pasa
        $utc = $s->fresh()->updated_at->copy()->utc()->format('Y-m-d\TH:i:s\Z');
        $this->putJson(self::BASE . "/modulos/suppliers/{$s->id}", ['data' => ['company_name' => 'Final'], 'base_version' => $utc], $this->h($user))->assertOk();

        $this->putJson(self::BASE . '/modulos/suppliers/999999', ['data' => ['company_name' => 'X']], $this->h($user))->assertNotFound();
    }

    public function test_delete(): void
    {
        $user = $this->full();
        $s = $this->supplier();

        $this->deleteJson(self::BASE . "/modulos/suppliers/{$s->id}", [], $this->h($user))
            ->assertOk()->assertJsonPath('data', ['id' => $s->id, 'deleted' => true]);
        $this->assertDatabaseMissing('suppliers', ['id' => $s->id]);
        $this->assertDatabaseHas('system_logs', ['entity_type' => 'mobile_write', 'action' => 'delete', 'entity_id' => $s->id]);
    }

    public function test_action_and_domain_error(): void
    {
        $user = $this->full();
        $s = $this->supplier();

        $this->postJson(self::BASE . "/modulos/suppliers/{$s->id}/acciones/deactivate", ['data' => [], 'base_version' => $s->updated_at->toIso8601String()], $this->h($user))
            ->assertOk()->assertJsonPath('data.row.status', 'inactive');
        $this->assertDatabaseHas('system_logs', ['entity_type' => 'mobile_write', 'action' => 'action:deactivate']);

        // DomainException del adaptador → 422 {message}; nada queda a medias (transacción)
        $this->postJson(self::BASE . "/modulos/suppliers/{$s->id}/acciones/explode", ['data' => []], $this->h($user))
            ->assertStatus(422)->assertJsonPath('message', 'No se puede: regla de negocio.');
        $this->assertSame('inactive', $s->fresh()->status);
        $this->assertNotSame('explotado', $s->fresh()->notes);

        $this->postJson(self::BASE . "/modulos/suppliers/{$s->id}/acciones/no-existe", ['data' => []], $this->h($user))->assertNotFound();
    }

    public function test_write_permissions(): void
    {
        $s = $this->supplier();

        // create sin view → 403
        $noView = $this->staff('SinVer', [['suppliers', 'create'], ['suppliers', 'edit']]);
        $this->postJson(self::BASE . '/modulos/suppliers', ['data' => ['company_name' => 'X']], $this->h($noView))->assertForbidden();
        $this->putJson(self::BASE . "/modulos/suppliers/{$s->id}", ['data' => ['company_name' => 'X']], $this->h($noView))->assertForbidden();

        // view sin create → 403
        $viewer = $this->staff('Lector', [['suppliers', 'view'], ['suppliers', 'edit']]);
        $this->postJson(self::BASE . '/modulos/suppliers', ['data' => ['company_name' => 'X']], $this->h($viewer))->assertForbidden();
        $this->deleteJson(self::BASE . "/modulos/suppliers/{$s->id}", [], $this->h($viewer))->assertForbidden();
        // acción con permiso 'delete' declarado
        $this->postJson(self::BASE . "/modulos/suppliers/{$s->id}/acciones/explode", ['data' => []], $this->h($viewer))->assertForbidden();

        // admin_only: aunque tenga el permiso
        $withPerm = $this->staff('Config', [['settings', 'view'], ['settings', 'edit']]);
        $this->putJson(self::BASE . "/modulos/settings/{$s->id}", ['data' => ['company_name' => 'X']], $this->h($withPerm))->assertForbidden();
        $this->putJson(self::BASE . "/modulos/settings/{$s->id}", ['data' => ['company_name' => 'Por admin']], $this->h($this->staff('Administrador')))->assertOk();
        // settings no declara create → 404
        $this->postJson(self::BASE . '/modulos/settings', ['data' => ['company_name' => 'X']], $this->h($this->staff('Administrador')))->assertNotFound();

        $this->assertSame('Por admin', $s->fresh()->company_name);
    }

    // ── Idempotencia ────────────────────────────────────────────────────────

    public function test_idempotency_replay_and_reuse_rules(): void
    {
        $user = $this->full();
        $body = ['data' => ['company_name' => 'Una sola vez']];

        $first = $this->postJson(self::BASE . '/modulos/suppliers', $body, $this->h($user, 'idem-1'))->assertCreated();
        $this->postJson(self::BASE . '/modulos/suppliers', $body, $this->h($user, 'idem-1'))
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.id', $first->json('data.id'));
        $this->assertSame(1, Supplier::where('company_name', 'Una sola vez')->count());

        // Mismo usuario, otro cuerpo → 422
        $this->postJson(self::BASE . '/modulos/suppliers', ['data' => ['company_name' => 'Otro']], $this->h($user, 'idem-1'))
            ->assertStatus(422)->assertJsonPath('message', 'Idempotency-Key reutilizada con otra petición.');
        // Otra ruta → 422
        $this->putJson(self::BASE . '/modulos/suppliers/' . $first->json('data.id'), $body, $this->h($user, 'idem-1'))->assertStatus(422);
        // Otro usuario → 422
        $this->postJson(self::BASE . '/modulos/suppliers', $body, $this->h($this->full(), 'idem-1'))->assertStatus(422);

        // Sin cabecera o inválida → 400
        $this->postJson(self::BASE . '/modulos/suppliers', $body, ['Authorization' => $this->h($user)['Authorization']])->assertStatus(400);
        $this->postJson(self::BASE . '/modulos/suppliers', $body, $this->h($user, 'con espacio'))->assertStatus(400);

        // Un 422 de validación también se guarda y se repite
        $this->postJson(self::BASE . '/modulos/suppliers', ['data' => []], $this->h($user, 'idem-422'))->assertStatus(422);
        $this->postJson(self::BASE . '/modulos/suppliers', ['data' => []], $this->h($user, 'idem-422'))
            ->assertStatus(422)->assertHeader('Idempotent-Replayed', 'true');
    }

    public function test_idempotency_in_progress_returns_409_retry_after(): void
    {
        $user = $this->full();
        $body = ['data' => ['company_name' => 'Simultáneo']];

        // Otra petición con la misma clave ya reservó (aún sin terminar)
        MobileIdempotencyKey::create([
            'key' => 'carrera-1', 'user_id' => $user->id, 'method' => 'POST', 'path' => 'api/mobile/v1/modulos/suppliers',
            'request_hash' => $this->hashFor($body),
        ]);

        $this->postJson(self::BASE . '/modulos/suppliers', $body, $this->h($user, 'carrera-1'))
            ->assertStatus(409)->assertJsonPath('retry_after', 2);
        $this->assertSame(0, Supplier::where('company_name', 'Simultáneo')->count());

        // Reserva abandonada (más de 5 min) → se toma y se procesa
        MobileIdempotencyKey::where('key', 'carrera-1')->update(['updated_at' => now()->subMinutes(10)]);
        $this->postJson(self::BASE . '/modulos/suppliers', $body, $this->h($user, 'carrera-1'))->assertCreated();
    }

    private function hashFor(array $input): string
    {
        // Mismo cálculo que el middleware: input ordenado + archivos.
        $sort = function (array &$a) use (&$sort) {
            ksort($a);
            foreach ($a as &$v) {
                if (is_array($v)) {
                    $sort($v);
                }
            }
        };
        $sort($input);

        return hash('sha256', json_encode([$input, []], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    public function test_existing_report_endpoints_do_not_use_the_generic_middleware(): void
    {
        $route = app('router')->getRoutes()->getByName('mobile.v1.reportes.store');
        $this->assertNotContains('mobile.idempotent', $route->gatherMiddleware());
        $this->assertContains('mobile.idempotent', app('router')->getRoutes()->getByName('mobile.v1.modulos.store')->gatherMiddleware());
    }

    // ── Multipart ───────────────────────────────────────────────────────────

    public function test_multipart_with_file_and_put_override(): void
    {
        $user = $this->full();
        $file = UploadedFile::fake()->image('logo.jpg', 20, 20);

        $res = $this->post(self::BASE . '/modulos/suppliers', [
            'payload' => json_encode(['data' => ['company_name' => 'Con logo']]),
            'files'   => ['logo' => $file],
        ], $this->h($user, 'multi-1') + ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame('logo=logo.jpg', Supplier::find($res->json('data.id'))->notes);

        $s = Supplier::find($res->json('data.id'));
        $this->post(self::BASE . "/modulos/suppliers/{$s->id}", [
            '_method' => 'PUT',
            'payload' => json_encode(['data' => ['company_name' => 'Con logo 2'], 'base_version' => $s->updated_at->toIso8601String()]),
        ], $this->h($user, 'multi-2') + ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.title', 'Con logo 2');

        $this->post(self::BASE . '/modulos/suppliers', ['payload' => '{no es json'], $this->h($user) + ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('payload');
    }

    // ── Sync ────────────────────────────────────────────────────────────────

    public function test_sync_since_and_ids(): void
    {
        $user = $this->staff('Compras', [['suppliers', 'view']]);
        $old = $this->supplier(['company_name' => 'Viejo']);
        Supplier::whereKey($old->id)->update(['updated_at' => now()->subDays(3)]);
        $new = $this->supplier(['company_name' => 'Nuevo']);
        $h = $this->h($user);

        $all = $this->getJson(self::BASE . '/modulos/suppliers/sync', $h)->assertOk();
        $this->assertSame([$old->id, $new->id], array_column($all->json('data'), 'id'));
        $all->assertJsonPath('data.1.row.title', 'Nuevo')
            ->assertJsonPath('data.1.detail.title', 'Nuevo')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonStructure(['data' => [['id', 'version', 'row', 'detail' => ['fields', 'children']]], 'meta' => ['server_time', 'current_page', 'last_page']]);

        $since = urlencode(now()->subDay()->toIso8601String());
        $this->getJson(self::BASE . "/modulos/suppliers/sync?desde={$since}", $h)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $new->id);

        $this->getJson(self::BASE . '/modulos/suppliers/sync?ids=1', $h)
            ->assertOk()->assertExactJson(['ids' => [$old->id, $new->id]]);

        $this->getJson(self::BASE . '/modulos/suppliers/sync', $this->h($this->staff('Tecnico', [['service-reports', 'view']])))->assertForbidden();
        $this->getJson(self::BASE . '/modulos/suppliers/sync?desde=no-fecha', $this->h($user))->assertStatus(422);
    }

    // ── mobile:forms-check ──────────────────────────────────────────────────

    public function test_forms_check_validates_definitions(): void
    {
        $this->assertSame([], app(FormDefinitionValidator::class)->validate());
        $this->artisan('mobile:forms-check')->assertSuccessful();

        config()->set('mobile_forms.prueba.roto', [
            'adapter' => \stdClass::class,
            'model'   => 'App\\Models\\NoExiste',
            'fields'  => [
                ['key' => 'a', 'label' => 'A', 'type' => 'raro'],
                ['key' => 'b', 'label' => 'B', 'type' => 'relation', 'source' => ['model' => 'App\\Models\\Nada', 'label' => 'x']],
                ['key' => 'c', 'label' => 'C', 'type' => 'select'],
            ],
            'create'  => ['offline' => 'siempre'],
            'actions' => ['x' => ['offline' => 'full', 'permission' => 'aprobar']],
        ]);
        app()->forgetInstance(\App\Services\Mobile\Forms\FormRegistry::class);

        $errors = app(FormDefinitionValidator::class)->validate()['roto'] ?? [];
        $joined = implode("\n", $errors);
        foreach (['no existe en config/modules.php', 'no implementa ModuleFormAdapter', 'modelo inexistente', 'tipo inválido', 'source.model inexistente', 'select sin opciones', 'create.offline inválido', 'permiso inválido'] as $needle) {
            $this->assertStringContainsString($needle, $joined);
        }
        $this->artisan('mobile:forms-check')->assertFailed();
    }

    public function test_idempotency_prune_command(): void
    {
        $user = $this->full();
        MobileIdempotencyKey::create(['key' => 'vieja', 'user_id' => $user->id, 'method' => 'POST', 'path' => 'x', 'request_hash' => str_repeat('a', 64)]);
        MobileIdempotencyKey::where('key', 'vieja')->update(['created_at' => now()->subDays(31)]);
        MobileIdempotencyKey::create(['key' => 'nueva', 'user_id' => $user->id, 'method' => 'POST', 'path' => 'x', 'request_hash' => str_repeat('a', 64)]);

        $this->artisan('mobile:idempotency-prune')->assertSuccessful();
        $this->assertSame(['nueva'], MobileIdempotencyKey::pluck('key')->all());
    }
}

/** Adaptador de prueba: BaseAdapter + acción, archivo, warnings y occurred_at. */
class FakeSupplierAdapter extends BaseAdapter
{
    public function create(array $data, WriteContext $ctx): Model
    {
        $record = parent::create($data, $ctx);
        $record->notes = $ctx->file('logo') ? 'logo=' . $ctx->file('logo')->getClientOriginalName() : 'occurred=' . $ctx->occurredAt->toIso8601String();
        $record->save();
        $this->warn('Revisa el RFC.');

        return $record;
    }

    protected function assign(Model $record, array $validated, bool $updating): void
    {
        // Solo columnas reales (parent_id/items son campos de prueba del catálogo).
        parent::assign($record, array_intersect_key($validated, array_flip($record->getFillable())), $updating);
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        if ($action === 'deactivate') {
            $record->update(['status' => 'inactive']);

            return $record;
        }
        if ($action === 'explode') {
            $record->update(['notes' => 'explotado']);
            throw new DomainException('No se puede: regla de negocio.');
        }

        return parent::action($action, $record, $data, $ctx);
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return true;
    }

    public static function catalog(array $args): array
    {
        return [['value' => 1, 'label' => 'Especial uno'], ['value' => 2, 'label' => 'Especial dos']];
    }
}
