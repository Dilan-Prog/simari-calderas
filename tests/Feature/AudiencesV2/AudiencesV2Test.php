<?php

namespace Tests\Feature\AudiencesV2;

use App\Http\Controllers\Backend\AudiencesV2\Shape;
use App\Models\Audience;
use App\Models\AudienceMember;
use App\Models\EmailList;
use App\Models\Setting;
use App\Models\User;
use App\Services\AudienceBuilder;
use App\Services\AudienceMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Audiences\AudienceFixtures;
use Tests\TestCase;

/** Audiencias v2 (agente AUD): listado, ficha, crear / editar / eliminar, personalizadas con miembros manuales. */
class AudiencesV2Test extends TestCase
{
    use RefreshDatabase;
    use AudienceFixtures;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettings();
        $this->admin = $this->makeUser();
    }

    private function resetSettings(): void
    {
        $ref = new \ReflectionClass(Setting::class);
        if ($ref->hasProperty('cache')) {
            $p = $ref->getProperty('cache');
            $p->setAccessible(true);
            $p->setValue(null, []);
        }
        Cache::flush();
    }

    private function enable(bool $on = true): void
    {
        Setting::set('ui.sap_audiences', $on ? '1' : '0');
        $this->resetSettings();
    }

    private function manual(string $name, array $leads = []): Audience
    {
        $a = Audience::create(['name' => $name, 'type' => Audience::TYPE_MANUAL, 'entity' => 'leads', 'match' => 'all', 'rules' => [], 'created_by' => $this->admin->id]);
        if ($leads) {
            AudienceMembership::add($a, array_map(fn ($l) => $l->id, $leads), 'audiencias', $this->admin);
        }

        return $a->fresh();
    }

    public function test_interruptor_apagado_y_sin_modulo_v2_dan_404(): void
    {
        $a = $this->manual('Expo');
        $this->enable(false);
        $this->actingAs($this->admin)->get(route('admin.audiences-v2.index'))->assertNotFound();
        $this->get(route('admin.audiences-v2.show', $a))->assertNotFound();

        $this->enable();
        $u = $this->userWith(['audiences:view', 'audiences:edit']);
        $this->actingAs($u)->get(route('admin.audiences-v2.index'))->assertNotFound();
        $this->actingAs($u)->get(route('admin.audiences-v2.show', $a))->assertNotFound();
    }

    public function test_listado_datos_kpis_y_filtros(): void
    {
        $this->enable();
        $l1 = $this->lead(['contact_name' => 'Ana Correo', 'source' => 'correo', 'contact_email' => 'ana@x.com']);
        $this->manual('Expo Agua', [$l1]);
        Audience::create(['name' => 'Hoteles', 'entity' => 'both', 'match' => 'all', 'rules' => []]);

        $this->actingAs($this->admin)->get(route('admin.audiences-v2.index'))->assertOk()
            ->assertSee('Índice de Audiencias')->assertSee('Personalizadas')->assertSee('Inbox de correo')
            ->assertSee('Sincronizar con lista de correo')->assertDontSee('Importar');

        $d = $this->getJson(route('admin.audiences-v2.data'))->assertOk()->json();
        $this->assertSame(2, $d['total']);
        $rows = collect($d['rows'])->keyBy('name');
        $this->assertSame('manual', $rows['Expo Agua']['tipo']);
        $this->assertSame('cor', $rows['Expo Agua']['orig'], 'El origen de una personalizada sale de sus miembros');
        $this->assertSame(1, $rows['Expo Agua']['count']);
        $this->assertSame('mix', $rows['Hoteles']['orig']);
        $this->assertSame('—', $rows['Hoteles']['sync_label']);
        $this->assertSame(1, collect($d['kpis'])->firstWhere('key', 'personalizadas')['value']);

        $this->assertSame(['Expo Agua'], collect($this->getJson(route('admin.audiences-v2.data', ['tipo' => 'manual']))->json('rows'))->pluck('name')->all());
        $this->assertSame(['Hoteles'], collect($this->getJson(route('admin.audiences-v2.data', ['orig' => 'mix']))->json('rows'))->pluck('name')->all());
        $this->assertSame(['Expo Agua'], collect($this->getJson(route('admin.audiences-v2.data', ['q' => 'expo']))->json('rows'))->pluck('name')->all());

        // Celdas: nombre y descripción
        $id = $rows['Hoteles']['id'];
        $this->postJson(route('admin.audiences-v2.cells'), ['changes' => [['id' => $id, 'field' => 'name', 'value' => 'Hoteles 2027'], ['id' => $id, 'field' => 'tipo', 'value' => 'manual']]])
            ->assertOk()->assertJsonPath('saved', 1);
        $this->assertSame('Hoteles 2027', Audience::find($id)->name);
    }

    public function test_crear_personalizada_con_miembros_y_validaciones(): void
    {
        $this->enable();
        $a = $this->lead(['contact_name' => 'Luis', 'source' => 'whatsapp']);
        $b = $this->lead(['contact_name' => 'Andrea', 'source' => 'correo']);
        $this->actingAs($this->admin)->get(route('admin.audiences-v2.create'))->assertOk()
            ->assertSee('AUDIENCIA · PERSONALIZADA MANUAL')->assertSee('Agregar desde Inbox', false)->assertSee('AVANCE');

        $this->putJson(route('admin.audiences-v2.store'))->assertStatus(405);
        $r = $this->postJson(route('admin.audiences-v2.store'), ['name' => '', 'tipo' => 'manual', 'chEnt' => true, 'members' => [], 'sync' => true, 'list' => ''])
            ->assertStatus(422)->json();
        $this->assertSame('El nombre es obligatorio.', $r['errors']['name'][0]);
        $this->assertSame('Una audiencia personalizada necesita al menos un miembro: usa «Agregar desde Inbox…».', $r['errors']['members'][0]);
        $this->assertSame('Elige la lista de correo o «Crear lista nueva al sincronizar».', $r['errors']['list'][0]);
        $this->assertSame('miembros', $r['tabs']['members']);

        $res = $this->postJson(route('admin.audiences-v2.store'), [
            'name' => 'Expo Agua 2027 · invitados', 'desc' => 'Invitados', 'tipo' => 'manual', 'chEnt' => true, 'chCor' => true,
            'members' => [$a->id, $b->id, 999999], 'sync' => false, 'list' => '',
        ])->assertOk()->json();
        $aud = Audience::findOrFail($res['id']);
        $this->assertTrue($aud->isManual());
        $this->assertSame([], $aud->rules);
        $this->assertSame(2, $aud->members()->count());
        $this->assertSame('audiencias', $aud->members()->first()->source);
        $this->assertSame($this->admin->id, $aud->created_by);
        $this->assertSame(2, app(AudienceBuilder::class)->cachedCount($aud));

        $this->get(route('admin.audiences-v2.show', $aud))->assertOk()
            ->assertSee('AUD-' . str_pad((string) $aud->id, 4, '0', STR_PAD_LEFT))->assertSee('Luis')->assertSee('Andrea')
            ->assertSee('Miembros elegidos a mano desde la Bandeja de Leads');
        $this->get(route('admin.audiences-v2.edit', $aud))->assertOk()->assertSee('Editando');

        // Editar: quita a Andrea y la cambia de nombre (los miembros se aplican al guardar)
        $this->putJson(route('admin.audiences-v2.update', $aud), ['name' => 'Expo 2027', 'tipo' => 'manual', 'chEnt' => true, 'members' => [$a->id], 'sync' => false])
            ->assertOk();
        $this->assertSame(['Expo 2027', [$a->id]], [$aud->fresh()->name, $aud->members()->pluck('lead_id')->map(fn ($x) => (int) $x)->all()]);
    }

    public function test_crear_dinamica_guarda_origen_como_reglas_reales_y_conserva_otras(): void
    {
        $this->enable();
        $vip = $this->tag('VIP');
        $this->lead(['contact_name' => 'Correo VIP', 'source' => 'correo'], [$vip]);
        $this->lead(['contact_name' => 'WA VIP', 'source' => 'whatsapp'], [$vip]);

        $this->actingAs($this->admin);
        $p = $this->postJson(route('admin.audiences-v2.preview'), ['chCor' => true, 'rTag' => (string) $vip->id, 'match' => 'all'])->assertOk()->json();
        $this->assertSame([1, 0, 1], [$p['total'], $p['ent'], $p['cor']]);

        $r = $this->postJson(route('admin.audiences-v2.store'), ['name' => 'VIP por correo', 'tipo' => 'dinamica', 'chCor' => true, 'rTag' => (string) $vip->id, 'match' => 'all'])
            ->assertOk()->json();
        $a = Audience::findOrFail($r['id']);
        $this->assertFalse($a->isManual());
        $this->assertSame('leads', $a->entity);
        $this->assertEquals([
            ['field' => 'lead.source', 'op' => 'in', 'value' => ['correo']],
            ['field' => 'tags', 'op' => 'any', 'value' => [(string) $vip->id]],
        ], $a->rules);
        $this->assertSame(1, app(AudienceBuilder::class)->count($a->spec()));

        $f = Shape::decode($a);
        $this->assertSame([false, true, false, (string) $vip->id], [$f['chEnt'], $f['chCor'], $f['chCli'], $f['rTag']]);
        $this->get(route('admin.audiences-v2.show', $a))->assertOk()->assertSee('DINÁMICA POR REGLAS')->assertSee('Por regla')->assertSee('Correo VIP')->assertSee('Etiquetas más comunes')->assertSee('VIP');

        // Una regla que el formulario no pinta se conserva al guardar en v2
        $a->update(['rules' => array_merge($a->rules, [['field' => 'company', 'op' => 'contains', 'value' => 'Hotel']])]);
        $f = Shape::decode($a->fresh());
        $this->assertCount(1, $f['extra']);
        $this->get(route('admin.audiences-v2.edit', $a))->assertOk()->assertSee('Otras reglas')->assertSee('Empresa contiene: Hotel');
        $this->putJson(route('admin.audiences-v2.update', $a), ['name' => 'VIP por correo', 'tipo' => 'dinamica', 'chCor' => true, 'rTag' => (string) $vip->id, 'match' => 'all', 'extra' => $f['extra']])->assertOk();
        $this->assertTrue(collect($a->fresh()->rules)->contains(fn ($r) => $r['field'] === 'company' && $r['op'] === 'contains' && $r['value'] === 'Hotel'), 'La regla «Otras» se conserva');

        // «Cualquiera» con una sola bandeja: la regla de origen se sumaría (dato real) → error del diseño
        $this->postJson(route('admin.audiences-v2.store'), ['name' => 'X', 'tipo' => 'dinamica', 'chEnt' => true, 'match' => 'any', 'rTag' => (string) $vip->id])
            ->assertStatus(422)->assertJsonPath('tabs.chEnt', 'origen');
        $this->postJson(route('admin.audiences-v2.store'), ['name' => 'X', 'tipo' => 'dinamica', 'chEnt' => true, 'rCanal' => 'correo'])
            ->assertStatus(422)->assertJsonPath('errors.rCanal.0', 'El canal «Correo» solo existe en el Inbox de correo: actívalo en Origen y canales.');

        $this->get(route('admin.audiences-v2.show', $a))->assertOk()->assertSee('DINÁMICA POR REGLAS')->assertSee('Empresa contiene: Hotel');
    }

    public function test_dinamica_con_varias_etiquetas_y_canales(): void
    {
        $this->enable();
        [$rinnai, $honey, $otra] = [$this->tag('Rinnai'), $this->tag('Honeywell'), $this->tag('Otra')];
        $this->lead(['contact_name' => 'Correo Rinnai', 'source' => 'correo'], [$rinnai]);
        $this->lead(['contact_name' => 'WA Honeywell', 'source' => 'whatsapp'], [$honey]);
        $this->lead(['contact_name' => 'Llamada Honeywell', 'source' => 'llamada'], [$honey]);
        $this->lead(['contact_name' => 'WA Otra', 'source' => 'whatsapp'], [$otra]);
        $this->actingAs($this->admin);

        $def = ['tipo' => 'dinamica', 'chEnt' => true, 'chCor' => true, 'match' => 'all', 'rTag' => $rinnai->id . ',' . $honey->id];
        $p = $this->postJson(route('admin.audiences-v2.preview'), $def)->assertOk()->json();
        $this->assertSame([3, 2, 1], [$p['total'], $p['ent'], $p['cor']]);

        $id = $this->postJson(route('admin.audiences-v2.store'), $def + ['name' => 'Marcas', 'rCanal' => 'correo,whatsapp'])->assertOk()->json('id');
        $a = Audience::findOrFail($id);
        $this->assertEquals([
            ['field' => 'lead.source', 'op' => 'in', 'value' => ['correo', 'whatsapp']],
            ['field' => 'tags', 'op' => 'any', 'value' => [(string) $rinnai->id, (string) $honey->id]],
        ], $a->rules);
        $this->assertSame(2, app(AudienceBuilder::class)->count($a->spec()));

        $f = Shape::decode($a);
        $this->assertSame(['correo,whatsapp', $def['rTag'], true, true, []], [$f['rCanal'], $f['rTag'], $f['chEnt'], $f['chCor'], $f['extra']]);
        $this->get(route('admin.audiences-v2.edit', $a))->assertOk()->assertSee('data-auf-multi="rTag"', false)->assertSee('value="' . $def['rTag'] . '"', false);

        // Varios canales con una sola bandeja: avisa el canal que no cabe.
        $this->postJson(route('admin.audiences-v2.store'), ['chCor' => false, 'name' => 'Y', 'rCanal' => 'whatsapp,correo'] + $def)
            ->assertStatus(422)->assertJsonPath('tabs.rCanal', 'reglas');
        $this->postJson(route('admin.audiences-v2.store'), ['chEnt' => false, 'name' => 'Y', 'rCanal' => 'correo,llamada'] + $def)
            ->assertStatus(422)->assertJsonPath('errors.rCanal.0', 'El canal «Llamada» solo existe en el Inbox de entrada: actívalo en Origen y canales.');
    }

    public function test_personalizada_solo_cuenta_sus_miembros_en_el_builder_y_la_pantalla_clasica(): void
    {
        $this->enable();
        $in = $this->lead(['contact_name' => 'Dentro Lead']);
        $this->lead(['contact_name' => 'Fuera Lead']);
        $a = $this->manual('Solo una', [$in]);

        $b = app(AudienceBuilder::class);
        $this->assertSame(1, $b->count($a->spec()));
        $this->assertNull($b->customerQuery($a->spec()));
        $this->assertSame(['Dentro Lead'], collect($b->preview($a->spec())['members'])->pluck('name')->all());

        $this->actingAs($this->admin)->get(route('admin.audiences.show', $a))->assertOk()->assertSee('Dentro Lead')->assertDontSee('Fuera Lead');
        $this->get(route('admin.audiences.index'))->assertOk()->assertSee('Solo una');
        $this->assertSame(1, $a->fresh()->last_count);
    }

    public function test_agregar_quitar_miembros_y_ayuda_f4(): void
    {
        $this->enable();
        $wa = $this->lead(['contact_name' => 'Luis WA', 'source' => 'whatsapp']);
        $mail = $this->lead(['contact_name' => 'Andrea Mail', 'source' => 'correo', 'contact_email' => 'a@x.com']);
        $a = $this->manual('Expo', [$wa]);
        $dyn = Audience::create(['name' => 'Din', 'entity' => 'leads', 'match' => 'all', 'rules' => []]);

        $this->actingAs($this->admin);
        $this->postJson(route('admin.audiences-v2.members.add', $a), ['lead_ids' => [$wa->id, $mail->id]])->assertOk()
            ->assertJsonPath('added', 1)->assertJsonPath('already', 1)->assertJsonPath('total', 2);
        $this->postJson(route('admin.audiences-v2.members.add', $dyn), ['lead_ids' => [$wa->id]])->assertStatus(422)
            ->assertJsonPath('message', 'Las audiencias dinámicas no aceptan miembros a mano');

        $m = $this->getJson(route('admin.audiences-v2.members', $a))->assertOk()->json();
        $this->assertTrue($m['manual']);
        $this->assertSame(2, $m['total']);
        $row = collect($m['rows'])->firstWhere('name', 'Andrea Mail');
        $this->assertSame(['Correo', 'Inbox de correo', 'a@x.com'], [$row['canal'], $row['inbox'], $row['email']]);

        // F4: solo Inbox de entrada; marca a quien ya es miembro
        $f4 = $this->getJson(route('admin.audiences-v2.leads-f4', ['ent' => 1, 'audience' => $a->id]))->assertOk()->json();
        $this->assertSame(['Luis WA'], collect($f4['rows'])->pluck('name')->all());
        $this->assertTrue($f4['rows'][0]['member']);
        $this->assertFalse(collect($f4['chans'])->firstWhere('value', 'correo')['allowed']);
        $this->assertSame(['Andrea Mail'], collect($this->getJson(route('admin.audiences-v2.leads-f4', ['q' => 'andrea']))->json('rows'))->pluck('name')->all());

        $this->postJson(route('admin.audiences-v2.members.remove', $a), ['lead_ids' => [$wa->id]])->assertOk()->assertJsonPath('removed', 1);
        $this->assertSame(1, $a->members()->count());
        $this->assertDatabaseHas('leads', ['id' => $wa->id]);
    }

    public function test_eliminar_definitivo_con_donde_se_usa(): void
    {
        $this->enable();
        $l = $this->lead();
        $list = EmailList::create(['name' => 'Audiencia: Expo', 'type' => 'static']);
        $a = $this->manual('Expo', [$l]);
        $a->forceFill(['email_list_id' => $list->id])->save();

        $this->actingAs($this->admin);
        $items = $this->getJson(route('admin.audiences-v2.delete.check', ['ids' => [$a->id]]))->assertOk()->json('items');
        $labels = collect($items[0]['warnings'])->pluck('label')->all();
        $this->assertContains('Lista de correo «Audiencia: Expo»: se conserva con sus miembros y deja de sincronizarse', $labels);
        $this->assertContains('1 miembro manual: se quita de la audiencia; los leads siguen en su bandeja', $labels);

        $this->postJson(route('admin.audiences-v2.delete.apply'), ['ids' => [$a->id]])->assertOk()->assertJsonPath('deleted', [$a->id]);
        $this->assertDatabaseMissing('audiences', ['id' => $a->id]);
        $this->assertSame(0, AudienceMember::where('audience_id', $a->id)->count());
        $this->assertDatabaseHas('leads', ['id' => $l->id]);
        $this->assertDatabaseHas('email_lists', ['id' => $list->id]);
    }

    public function test_permisos_de_escritura(): void
    {
        $this->enable();
        $l = $this->lead();
        $a = $this->manual('Expo', [$l]);
        $viewer = $this->userWith(['audiences:view', 'audiences-v2:view']);

        $this->actingAs($viewer)->get(route('admin.audiences-v2.index'))->assertOk()->assertSee('Solo lectura');
        $this->get(route('admin.audiences-v2.show', $a))->assertOk();
        $this->postJson(route('admin.audiences-v2.store'), ['name' => 'X'])->assertForbidden();
        $this->putJson(route('admin.audiences-v2.update', $a), ['name' => 'X'])->assertForbidden();
        $this->postJson(route('admin.audiences-v2.members.add', $a), ['lead_ids' => [$l->id]])->assertForbidden();
        $this->getJson(route('admin.audiences-v2.leads-f4'))->assertForbidden();
        $this->postJson(route('admin.audiences-v2.delete.apply'), ['ids' => [$a->id]])->assertForbidden();
        $this->postJson(route('admin.audiences-v2.sync', $a))->assertForbidden();
        $this->assertDatabaseHas('audiences', ['id' => $a->id, 'name' => 'Expo']);
    }

    public function test_duplicar_y_sincronizar(): void
    {
        $this->enable();
        $c = $this->customer(['email' => 'cli@x.com']);
        $l = $this->lead(['contact_name' => 'Con cliente', 'customer_id' => $c->id]);
        $a = $this->manual('Expo', [$l]);

        $this->actingAs($this->admin)->get(route('admin.audiences-v2.create', ['copiar' => $a->id]))->assertOk()
            ->assertSee('Expo (copia)')->assertSee('Con cliente');

        $this->postJson(route('admin.audiences-v2.sync', $a))->assertOk()->assertJsonPath('list', 'Audiencia: Expo');
        $list = EmailList::where('name', 'Audiencia: Expo')->firstOrFail();
        $this->assertSame($list->id, $a->fresh()->email_list_id);
        $this->assertSame([$c->id], $list->members()->pluck('customers.id')->map(fn ($x) => (int) $x)->all());

        $empty = Audience::create(['name' => 'Vacía', 'type' => Audience::TYPE_MANUAL, 'entity' => 'leads', 'match' => 'all', 'rules' => []]);
        $this->postJson(route('admin.audiences-v2.sync', $empty))->assertStatus(422);

        // Destino apagado en Editar: la lista se desliga y conserva sus miembros
        $this->putJson(route('admin.audiences-v2.update', $a), ['name' => 'Expo', 'tipo' => 'manual', 'chEnt' => true, 'members' => [$l->id], 'sync' => false])->assertOk();
        $this->assertNull($a->fresh()->email_list_id);
        $this->assertSame(1, $list->members()->count());

        $this->postJson(route('admin.audiences-v2.bulk'), ['action' => 'recount', 'ids' => [$a->id]])->assertOk()->assertJsonPath('results.0.count', 1);
    }

    public function test_tarjeta_audiencias_en_la_ficha_del_cliente_y_del_lead(): void
    {
        $this->enable();
        $c = $this->customer(['first_name' => 'Rosa', 'last_name' => 'Paz', 'email' => 'rosa@x.com']);
        $lead = $this->lead(['contact_name' => 'Rosa lead', 'customer_id' => $c->id]);
        $solo = $this->lead(['contact_name' => 'Sin cliente']);
        $expo = $this->manual('Expo', [$solo]);
        $otra = $this->manual('Otra');
        $regla = Audience::create(['name' => 'Todos los clientes', 'entity' => 'customers', 'match' => 'all', 'rules' => []]);
        $url = fn (string $r, string $t, int $id, array $x = []) => route('admin.audiences-v2.contact.' . $r, array_merge([$t, $id], $x));
        $names = fn (string $t, int $id) => array_column($this->getJson($url('index', $t, $id))->assertOk()->json('items'), 'name');

        $this->actingAs($this->admin);
        $this->assertSame(['Todos los clientes'], $names('cliente', $c->id));
        $this->assertSame(['Expo'], $names('lead', $solo->id));
        $this->assertSame(['Expo', 'Otra'], array_column($this->getJson($url('options', 'cliente', $c->id))->assertOk()->json('rows'), 'name'));

        // Se agrega el cliente y su lead lo dice también; repetirlo no duplica.
        $this->postJson($url('add', 'cliente', $c->id), ['audience_ids' => [$expo->id, $regla->id]])->assertOk()->assertJsonPath('message', 'Agregado a «Expo»');
        $this->postJson($url('add', 'lead', $lead->id), ['audience_ids' => [$expo->id]])->assertOk();
        $this->assertSame(['Expo', 'Todos los clientes'], $names('lead', $lead->id));
        $this->assertSame(2, $expo->members()->count());

        // Cuenta en la audiencia: conteo, tabla, lista de correo y guardar sin perderlo.
        $b = app(AudienceBuilder::class);
        $this->assertSame(2, $b->count($expo->spec()));
        $this->assertSame([$c->id], $b->emailListTargets($expo->spec())['customer_ids']);
        $this->get(route('admin.audiences-v2.show', $expo))->assertOk()->assertSee('Rosa Paz');
        $this->get(route('admin.audiences-v2.index'))->assertOk();
        $this->assertSame('mix', collect($this->getJson(route('admin.audiences-v2.data'))->json('rows'))->firstWhere('name', 'Expo')['orig']);
        $save = ['name' => 'Expo', 'tipo' => 'manual', 'chEnt' => true, 'sync' => false, 'list' => ''];
        $this->putJson(route('admin.audiences-v2.update', $expo), $save + ['members' => [$solo->id, -$c->id]])->assertOk();
        $this->assertSame(2, $expo->members()->count());
        $this->putJson(route('admin.audiences-v2.update', $expo), $save + ['members' => [-$c->id]])->assertOk();
        $this->assertSame([$c->id], $expo->members()->pluck('customer_id')->all());

        $this->deleteJson($url('remove', 'lead', $lead->id, [$expo->id]))->assertOk();
        $this->assertSame(['Todos los clientes'], $names('cliente', $c->id));
        $this->deleteJson($url('remove', 'cliente', $c->id, [$regla->id]))->assertStatus(422);

        $this->postJson(route('admin.audiences-v2.contact.create'), ['name' => 'expo'])->assertStatus(422);
        $this->postJson(route('admin.audiences-v2.contact.create'), ['name' => 'Feria 2027'])->assertCreated()->assertJsonPath('row.label', 'Feria 2027');

        $reader = $this->userWith(['audiences:view', 'audiences-v2:view', 'clients:view']);
        $this->actingAs($reader)->getJson($url('index', 'cliente', $c->id))->assertOk()->assertJsonPath('canEdit', false);
        $this->postJson($url('add', 'cliente', $c->id), ['audience_ids' => [$otra->id]])->assertForbidden();
        $this->getJson($url('index', 'lead', $solo->id))->assertForbidden();
    }

    public function test_la_lista_de_clientes_trae_sitio_web_y_audiencias(): void
    {
        $this->enable();
        Setting::set('ui.sap_clients', '1');
        $this->resetSettings();
        $rosa = $this->customer(['company' => 'Rosa SA', 'website' => 'https://rosa.mx']);
        $luis = $this->customer(['company' => 'Luis SA', 'status' => 'inactive']);
        AudienceMembership::addCustomers($this->manual('Expo'), [$rosa->id], 'ficha_cliente', $this->admin);
        $this->manual('Feria', [$this->lead(['customer_id' => $luis->id])]);
        Audience::create(['name' => 'Todos', 'entity' => 'customers', 'match' => 'all', 'rules' => []]);
        $data = fn (array $q = []) => collect($this->getJson(route('admin.clients-v2.data', $q))->assertOk()->json('rows'))->keyBy('company');

        $this->actingAs($this->admin);
        $rows = $data();
        $this->assertSame(['https://rosa.mx', 'Expo, Todos'], [$rows['Rosa SA']['website'], $rows['Rosa SA']['audiences']]);
        $this->assertSame('Feria, Todos', $rows['Luis SA']['audiences']);
        $this->assertSame(['Rosa SA'], $data(['cf' => ['audiences' => 'exp']])->keys()->all());
        $this->assertSame(['Luis SA'], $data(['cf' => ['audiences' => 'feria']])->keys()->all());
        $this->assertCount(0, $data(['cf' => ['audiences' => 'nada']]));
        $this->assertSame(['Rosa SA'], $data(['cf' => ['website' => 'rosa']])->keys()->all());
        $this->assertCount(2, $data(['sort_col' => 'audiences']));

        $cols = collect(app(\App\Http\Controllers\Backend\ClientsV2\ListController::class)->columns())->keyBy('key');
        $this->assertFalse($cols['website']['visible'] || $cols['audiences']['visible']);
        $this->enable(false);
        $this->assertNull(collect(app(\App\Http\Controllers\Backend\ClientsV2\ListController::class)->columns())->firstWhere('key', 'audiences'));
        $this->assertSame('', $data()['Rosa SA']['audiences']);
    }

    public function test_audiencias_se_editan_en_la_hoja_de_clientes(): void
    {
        $this->enable();
        Setting::set('ui.sap_clients', '1');
        $this->resetSettings();
        $c = $this->customer(['company' => 'Rosa SA']);
        [$expo, $feria, $otra] = [$this->manual('Expo'), $this->manual('Feria', [$this->lead(['customer_id' => $c->id])]), $this->manual('Otra')];
        $regla = Audience::create(['name' => 'Todos', 'entity' => 'customers', 'match' => 'all', 'rules' => []]);
        $row = fn () => $this->getJson(route('admin.clients-v2.data'))->assertOk()->json('rows.0');
        $save = fn ($value, $from) => $this->postJson(route('admin.clients-v2.cells'), ['changes' => [['id' => $c->id, 'field' => 'audiences', 'value' => $value, 'from' => $from]]]);

        $this->actingAs($this->admin);
        $r = $row();
        $this->assertSame([(string) $feria->id, [$feria->id => 'Feria'], ['Todos'], 'Feria, Todos'], [$r['audience_ids'], $r['audience_names'], $r['audience_fixed'], $r['audiences']]);
        $f4 = $this->getJson(route('admin.clients-v2.f4', 'audiences'))->assertOk()->assertJsonPath('allowCreate', true);
        $this->assertSame(['Expo', 'Feria', 'Otra'], array_column($f4->json('rows'), 'name'));

        // Varias a la vez.
        $save("{$expo->id},{$feria->id},{$otra->id}", (string) $feria->id)->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('Expo, Feria, Otra, Todos', $row()['audiences']);

        // Quitar una donde estaba por su lead; «Expo» no se veía al editar (la agregó otra persona) y se respeta.
        $save((string) $otra->id, "{$feria->id},{$otra->id}")->assertJsonPath('ok', true);
        $this->assertSame('Expo, Otra, Todos', $row()['audiences']);
        $this->assertSame(0, (int) $feria->fresh()->last_count);

        // Una por reglas o borrada no se acepta; dejar vacío quita las personalizadas.
        $save((string) $regla->id, '')->assertJsonPath('ok', false);
        $save('999999', '')->assertJsonPath('ok', false);
        $save(null, "{$expo->id},{$otra->id}")->assertJsonPath('ok', true);
        $this->assertSame('Todos', $row()['audiences']);

        $u = $this->userWith(['clients:view', 'clients:edit', 'clients-v2:view', 'clients-v2:edit', 'audiences:view', 'audiences-v2:view']);
        $this->actingAs($u);
        $save((string) $expo->id, '')->assertJsonPath('ok', false);
        $this->assertFalse(collect(app(\App\Http\Controllers\Backend\ClientsV2\ListController::class)->columns())->firstWhere('key', 'audiences')['editable']);
        $this->getJson(route('admin.clients-v2.f4', 'audiences'))->assertOk()->assertJsonPath('allowCreate', false);
    }

    public function test_antes_de_la_migracion_solo_acepta_leads(): void
    {
        $this->enable();
        Cache::put('audiences.customers_ready', false);
        $a = $this->manual('Expo', [$this->lead()]);
        $c = $this->customer();
        $this->actingAs($this->admin)->getJson(route('admin.audiences-v2.contact.index', ['cliente', $c->id]))->assertOk()->assertJsonPath('canEdit', false);
        $this->postJson(route('admin.audiences-v2.contact.add', ['cliente', $c->id]), ['audience_ids' => [$a->id]])->assertForbidden();
        $this->get(route('admin.audiences-v2.show', $a))->assertOk();
    }
}
