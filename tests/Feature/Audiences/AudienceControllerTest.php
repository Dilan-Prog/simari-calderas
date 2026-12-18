<?php

namespace Tests\Feature\Audiences;

use App\Models\Audience;
use App\Models\EmailList;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use ReflectionProperty;
use Tests\TestCase;

class AudienceControllerTest extends TestCase
{
    use RefreshDatabase;
    use AudienceFixtures;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        (new ReflectionProperty(Setting::class, 'cache'))->setValue(null, []);
        $this->admin = $this->makeUser();
    }

    private function audience(array $attrs = []): Audience
    {
        return Audience::create(array_merge(['name' => 'Prueba', 'entity' => 'leads', 'match' => 'all', 'rules' => []], $attrs));
    }

    public function test_index_crear_editar_y_ver(): void
    {
        $vip = $this->tag('VIP');
        $lead = $this->lead(['contact_name' => 'Ana Lead', 'contact_email' => 'ana@x.com'], [$vip]);
        $this->lead(['contact_name' => 'Sin Tag']);

        $this->actingAs($this->admin)->get(route('admin.audiences.index'))->assertOk()->assertSee('Aún no hay audiencias');
        $this->get(route('admin.audiences.create'))->assertOk()->assertSee('audCatalog', false)->assertSee('Etiquetas')->assertSee('VIP');

        $this->post(route('admin.audiences.store'), [
            'name' => 'Clientes VIP', 'description' => 'Con etiqueta VIP', 'entity' => 'leads', 'match' => 'all',
            'rules' => json_encode([['field' => 'tags', 'op' => 'any', 'value' => [(string) $vip->id]], ['field' => 'company', 'op' => 'contains', 'value' => '']]),
        ])->assertRedirect();

        $a = Audience::firstOrFail();
        $this->assertSame([['field' => 'tags', 'op' => 'any', 'value' => [(string) $vip->id]]], $a->rules, 'Las reglas incompletas no se guardan');
        $this->assertSame($this->admin->id, $a->created_by);

        $this->get(route('admin.audiences.index'))->assertOk()->assertSee('Clientes VIP')->assertSee('Leads');
        $this->assertSame(1, $a->fresh()->last_count);
        $this->assertNotNull($a->fresh()->last_computed_at);

        $this->get(route('admin.audiences.show', $a))->assertOk()
            ->assertSee('Ana Lead')->assertDontSee('Sin Tag')
            ->assertSee('Etiquetas tiene alguna de: VIP')
            ->assertSee(route('admin.leads-inbox.index', ['lead' => $lead->id]), false);
        $this->get(route('admin.audiences.show', [$a, 'q' => 'nadie']))->assertOk()->assertSee('Nadie coincide con la búsqueda');
        $this->get(route('admin.audiences.edit', $a))->assertOk()->assertSee('Guardar cambios');

        $this->put(route('admin.audiences.update', $a), ['name' => 'Todos', 'entity' => 'both', 'match' => 'any', 'rules' => '[]'])
            ->assertRedirect(route('admin.audiences.show', $a));
        $this->assertSame(['Todos', 'both', 'any', []], [$a->fresh()->name, $a->fresh()->entity, $a->fresh()->match, $a->fresh()->rules]);

        $this->delete(route('admin.audiences.destroy', $a))->assertRedirect(route('admin.audiences.index'));
        $this->assertSame(0, Audience::count());
    }

    public function test_validacion_de_nombre_y_tipo(): void
    {
        $this->actingAs($this->admin)->post(route('admin.audiences.store'), ['name' => '', 'entity' => 'otros', 'match' => 'all'])
            ->assertSessionHasErrors(['name', 'entity']);
    }

    public function test_vista_previa_devuelve_conteo_y_primeros_20(): void
    {
        $vip = $this->tag('VIP');
        for ($i = 0; $i < 25; $i++) {
            $this->lead(['source' => 'whatsapp', 'contact_name' => 'WA ' . $i], [$vip]);
        }
        $this->lead(['source' => 'correo']);

        $res = $this->actingAs($this->admin)->postJson(route('admin.audiences.preview'), [
            'entity' => 'leads', 'match' => 'all',
            'rules'  => [['field' => 'lead.source', 'op' => 'in', 'value' => ['whatsapp']]],
        ])->assertOk();

        $res->assertJsonPath('count', 25)->assertJsonCount(20, 'members');
        $this->assertSame('lead', $res->json('members.0.type'));
        $this->assertSame('VIP', $res->json('members.0.tags.0.name'));
        $this->assertArrayHasKey('url', $res->json('members.0'));

        // También acepta las reglas como JSON (formulario) y sin reglas devuelve todos
        $this->postJson(route('admin.audiences.preview'), ['entity' => 'leads', 'rules' => '[]'])->assertOk()->assertJsonPath('count', 26);
        $this->postJson(route('admin.audiences.preview'), ['entity' => 'x'])->assertStatus(422);
    }

    public function test_exportar_lista_completa_csv(): void
    {
        $vip = $this->tag('VIP');
        $this->customer(['first_name' => 'Ana', 'last_name' => 'Pérez', 'company' => '=HYPERLINK()', 'email' => ' Ana@X.com', 'phone' => '55 1234 5678'], [$vip]);
        $this->lead(['contact_name' => 'Luis', 'contact_email' => 'luis@x.com'], [$vip]);
        $a = $this->audience(['entity' => 'both', 'rules' => [['field' => 'tags', 'op' => 'any', 'value' => [$vip->id]]]]);

        $res = $this->actingAs($this->admin)->get(route('admin.audiences.export', $a))->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_map('str_getcsv', array_values(array_filter(explode("\n", substr($csv, 3)))));
        $this->assertSame(['Tipo', 'Nombre', 'Empresa', 'Correo', 'Teléfono', 'Etiquetas'], $lines[0]);
        $this->assertSame(['Cliente', 'Ana Pérez', "'=HYPERLINK()", 'ana@x.com', '+525512345678', 'VIP'], $lines[1]);
        $this->assertSame(['Lead', 'Luis', '', 'luis@x.com', '', 'VIP'], $lines[2]);
    }

    public function test_exportar_customer_match_plano_y_con_sha256(): void
    {
        $c = $this->customer(['first_name' => ' Ana ', 'last_name' => 'Pérez', 'email' => '  ANA@Gmail.com ', 'phone' => '(55) 1234-5678']);
        DB::table('customer_addresses')->insert(['customer_id' => $c->id, 'postal_code' => '64000', 'country' => 'México', 'is_default' => 1, 'address_line1' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        $this->customer(['first_name' => 'Sin', 'last_name' => 'Datos']); // sin correo ni teléfono: no se exporta
        $a = $this->audience(['entity' => 'customers']);

        $plain = $this->actingAs($this->admin)->get(route('admin.audiences.export-match', $a))->assertOk()->streamedContent();
        $lines = array_map('str_getcsv', array_values(array_filter(explode("\n", $plain))));
        $this->assertSame(['Email', 'Phone', 'First Name', 'Last Name', 'Country', 'Zip'], $lines[0]);
        $this->assertSame(['ana@gmail.com', '+525512345678', 'Ana', 'Pérez', 'MX', '64000'], $lines[1]);
        $this->assertCount(2, $lines);

        $hashed = $this->get(route('admin.audiences.export-match', [$a, 'hash' => 1]))->assertOk()->streamedContent();
        $lines = array_map('str_getcsv', array_values(array_filter(explode("\n", $hashed))));
        $this->assertSame([
            hash('sha256', 'ana@gmail.com'), hash('sha256', '+525512345678'), hash('sha256', 'ana'), hash('sha256', 'pérez'), 'MX', '64000',
        ], $lines[1]);
    }

    public function test_sincronizar_con_lista_de_correo(): void
    {
        $vip = $this->tag('VIP');
        $c1 = $this->customer(['email' => 'c1@x.com'], [$vip]);
        $c2 = $this->customer(['email' => 'c2@x.com']);
        $this->lead(['customer_id' => $c2->id, 'contact_email' => 'c2@x.com'], [$vip]); // lead ligado a cliente: entra como cliente
        $this->lead(['contact_email' => 'solo@x.com'], [$vip]);                           // sin cliente: se omite
        $c3 = $this->customer([], [$vip]);                                                 // sin correo
        $a = $this->audience(['name' => 'VIP', 'entity' => 'both', 'rules' => [['field' => 'tags', 'op' => 'any', 'value' => [$vip->id]]]]);

        $this->actingAs($this->admin)->post(route('admin.audiences.sync-list', $a))
            ->assertRedirect(route('admin.audiences.show', $a))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Se omitieron 1 lead(s)') && str_contains($m, '1 cliente(s) no tienen correo'));

        $list = EmailList::where('name', 'Audiencia: VIP')->firstOrFail();
        $this->assertSame('static', $list->type);
        $this->assertSame($list->id, $a->fresh()->email_list_id);
        $this->assertEqualsCanonicalizing([$c1->id, $c2->id, $c3->id], $list->members()->pluck('customers.id')->all());

        // Re-sincronizar actualiza la misma lista: quita a quien ya no cumple
        DB::table('customer_tag')->where('customer_id', $c3->id)->delete();
        $this->post(route('admin.audiences.sync-list', $a))->assertRedirect();
        $this->assertSame(1, EmailList::count());
        $this->assertEqualsCanonicalizing([$c1->id, $c2->id], $list->fresh()->members()->pluck('customers.id')->all());
    }

    public function test_permisos(): void
    {
        $a = $this->audience();

        $none = $this->userWith(['clients:view']);
        $this->actingAs($none)->get(route('admin.audiences.index'))->assertRedirect(route('admin.dashboard'));
        $this->actingAs($none)->postJson(route('admin.audiences.preview'), ['entity' => 'leads'])->assertForbidden();

        $viewer = $this->userWith(['audiences:view']);
        $this->actingAs($viewer)->get(route('admin.audiences.index'))->assertOk()->assertDontSee('+ Nueva audiencia');
        $this->get(route('admin.audiences.show', $a))->assertOk()->assertDontSee('Editar reglas')->assertDontSee('Sincronizar con lista de correo');
        $this->get(route('admin.audiences.export', $a))->assertOk();
        $this->get(route('admin.audiences.create'))->assertRedirect(route('admin.dashboard'));
        $this->post(route('admin.audiences.store'), ['name' => 'x', 'entity' => 'leads', 'match' => 'all'])->assertRedirect(route('admin.dashboard'));
        $this->put(route('admin.audiences.update', $a), ['name' => 'x', 'entity' => 'leads', 'match' => 'all'])->assertRedirect(route('admin.dashboard'));
        $this->post(route('admin.audiences.sync-list', $a))->assertRedirect(route('admin.dashboard'));
        $this->delete(route('admin.audiences.destroy', $a))->assertRedirect(route('admin.dashboard'));
        $this->assertSame('Prueba', $a->fresh()->name);

        $editor = $this->userWith(['audiences:view', 'audiences:create', 'audiences:edit']);
        $this->actingAs($editor)->get(route('admin.audiences.create'))->assertOk();
        $this->put(route('admin.audiences.update', $a), ['name' => 'Editada', 'entity' => 'leads', 'match' => 'all'])->assertRedirect();
        $this->assertSame('Editada', $a->fresh()->name);
        $this->delete(route('admin.audiences.destroy', $a))->assertRedirect(route('admin.dashboard'));
        $this->assertNotNull($a->fresh());
    }

    public function test_modulo_en_roles_y_menu(): void
    {
        $html = $this->actingAs($this->admin)->get(route('admin.roles.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-module="audiences"', $html);
        $this->assertStringNotContainsString('Otros módulos', $html);
        $start = strpos($html, 'Administración');
        $this->assertNotFalse($start);
        $this->assertGreaterThan($start, strpos($html, 'data-module="audiences"'));

        $this->get(route('admin.audiences.index'))->assertOk();
        // El menú lateral se retiró: el módulo sale en el menú del encabezado SAP (árbol de navegación).
        $tree = json_encode($this->getJson(route('admin.nav.tree'))->assertOk()->json('sections'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('"url":"' . route('admin.audiences.index') . '"', $tree);
        $this->assertStringContainsString('"label":"Audiencias"', $tree);
    }
}
