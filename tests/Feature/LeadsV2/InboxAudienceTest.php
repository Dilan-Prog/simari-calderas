<?php

namespace Tests\Feature\LeadsV2;

use App\Models\Audience;
use App\Models\AudienceMember;
use App\Models\Setting;
use App\Support\SapAudiencesUi;
use App\Support\SapLeadsUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «Agregar a audiencia…» en el Inbox de correo / Inbox de entrada v2 (agente INB). */
class InboxAudienceTest extends TestCase
{
    use RefreshDatabase;
    use LeadsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
        $this->enableLeadsV2(SapLeadsUi::SCREEN_ENTRY, SapLeadsUi::SCREEN_MAIL);
    }

    private function audOn(bool $inbox = true): void
    {
        Setting::set(SapAudiencesUi::SETTING_KEY, '1');
        Setting::set(SapAudiencesUi::INBOX_SETTING_KEY, $inbox ? '1' : '0');
        $this->resetSettingCache();
    }

    private function manual(string $name, array $attrs = []): Audience
    {
        return Audience::create(array_merge(['name' => $name, 'type' => Audience::TYPE_MANUAL, 'entity' => 'leads', 'match' => 'all', 'rules' => []], $attrs));
    }

    private function dynamic(string $name): Audience
    {
        return Audience::create(['name' => $name, 'type' => Audience::TYPE_RULES, 'entity' => 'leads', 'match' => 'all',
            'rules' => [['field' => 'lead.source', 'op' => 'in', 'value' => ['whatsapp']]], 'last_count' => 408]);
    }

    // ── apagado ─────────────────────────────────────────────────────────

    public function test_off_renders_nothing_and_routes_404(): void
    {
        $admin = $this->makeAdmin();
        $lead = $this->makeLead();
        $res = $this->actingAs($admin)->get(route('admin.leads-v2.inbox', ['box' => 'entrada', 'lead' => $lead->id]))->assertOk();
        $res->assertDontSee('data-lvi-aud', false)
            ->assertDontSee('Agregar a audiencia')
            ->assertDontSee('leads-inbox-audience.js', false)
            ->assertDontSee('¿A qué audiencia?');

        $this->actingAs($admin)->getJson(route('admin.leads-v2.audiences.options', ['box' => 'entrada']))->assertNotFound();
        $this->actingAs($admin)->postJson(route('admin.leads-v2.audiences.add'), ['box' => 'entrada', 'lead_ids' => [$lead->id], 'new_name' => 'X'])->assertNotFound();
        $this->assertSame(0, Audience::count());
    }

    public function test_screens_on_but_inbox_switch_off_still_hidden(): void
    {
        $this->audOn(false);
        $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.inbox', 'correo'))->assertOk()->assertDontSee('data-lvi-aud', false);
    }

    public function test_user_without_audiences_edit_does_not_see_it(): void
    {
        $this->audOn();
        $user = $this->userWith([['leads-inbox-v2', 'view'], ['leads-inbox', 'view'], ['audiences-v2', 'view'], ['audiences', 'view']]);
        $this->actingAs($user)->get(route('admin.leads-v2.inbox', 'entrada'))->assertOk()->assertDontSee('data-lvi-aud', false);
        $this->actingAs($user)->getJson(route('admin.leads-v2.audiences.options'))->assertNotFound();
    }

    // ── encendido ───────────────────────────────────────────────────────

    public function test_on_shows_button_chip_and_dialog(): void
    {
        $this->audOn();
        foreach (['entrada', 'correo'] as $box) {
            $lead = $this->makeLead(['source' => $box === 'correo' ? 'correo' : 'formulario']);
            $res = $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.inbox', ['box' => $box, 'lead' => $lead->id]))->assertOk();
            $res->assertSee('data-lvi-aud', false)
                ->assertSee('leads-inbox-audience.js', false)
                ->assertSee('leads-inbox-audience.css', false)
                ->assertSee('+ Agregar a audiencia…')
                ->assertSee('data-aud-sel', false)
                ->assertSee('Seleccionar')
                ->assertSee('leads seleccionados')
                ->assertSee('¿A qué audiencia?')
                ->assertSee('Audiencia existente')
                ->assertSee('Nueva audiencia personalizada')
                ->assertSee('Buscar audiencia (F4)…')
                ->assertSee($box === 'correo' ? 'con origen <b>Inbox de correo</b>' : 'con origen <b>Inbox de entrada</b>', false)
                ->assertSee(route('admin.leads-v2.audiences.options'), false);
        }
    }

    public function test_embed_still_shows_the_button(): void
    {
        $this->audOn();
        $lead = $this->makeLead();
        $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.inbox', ['box' => 'entrada', 'lead' => $lead->id, 'embed' => 1]))
            ->assertOk()
            ->assertSee('lvi--embed', false)
            ->assertSee('data-aud-open', false)
            ->assertSee('+ Agregar a audiencia…')
            ->assertSee('data-aud-dlg', false);
    }

    public function test_options_lists_only_manual_as_accepting(): void
    {
        $this->audOn();
        $lead = $this->makeLead(['contact_email' => null]);
        $other = $this->makeLead();
        $m = $this->manual('Expo Agua 2027 · invitados');
        AudienceMember::create(['audience_id' => $m->id, 'lead_id' => $lead->id, 'source' => 'inbox_entrada']);
        AudienceMember::create(['audience_id' => $m->id, 'lead_id' => $other->id, 'source' => 'inbox_correo']);
        $this->dynamic('WhatsApp sin responder');

        $res = $this->actingAs($this->makeAdmin())->getJson(route('admin.leads-v2.audiences.options', ['box' => 'entrada', 'lead_ids' => [$lead->id]]))->assertOk();
        $auds = collect($res->json('audiences'))->keyBy('name');
        $this->assertTrue($auds['Expo Agua 2027 · invitados']['accepts']);
        $this->assertSame('Personalizada', $auds['Expo Agua 2027 · invitados']['tipo']);
        $this->assertSame(2, $auds['Expo Agua 2027 · invitados']['members']);
        $this->assertSame('Mixta', $auds['Expo Agua 2027 · invitados']['origen']);
        $this->assertSame([$lead->id], $auds['Expo Agua 2027 · invitados']['has']);
        $this->assertFalse($auds['WhatsApp sin responder']['accepts']);
        $this->assertSame('Dinámica', $auds['WhatsApp sin responder']['tipo']);
        $this->assertSame(408, $auds['WhatsApp sin responder']['members']);
        // Personalizadas primero.
        $this->assertSame('Expo Agua 2027 · invitados', $res->json('audiences.0.name'));
        $this->assertSame($lead->id, $res->json('leads.0.id'));
        $this->assertNull($res->json('leads.0.email'));

        $q = $this->actingAs($this->makeAdmin())->getJson(route('admin.leads-v2.audiences.options', ['box' => 'entrada', 'q' => 'whatsapp']))->assertOk();
        $this->assertSame(['WhatsApp sin responder'], collect($q->json('audiences'))->pluck('name')->all());
    }

    public function test_add_to_existing_manual_audience(): void
    {
        $this->audOn();
        $admin = $this->makeAdmin();
        $a = $this->makeLead(['contact_name' => 'Patricia Gallardo']);
        $b = $this->makeLead(['contact_name' => 'Jorge Salas']);
        $m = $this->manual('Seguimiento albercas WhatsApp');
        AudienceMember::create(['audience_id' => $m->id, 'lead_id' => $b->id, 'source' => 'inbox_entrada']);

        $res = $this->actingAs($admin)->postJson(route('admin.leads-v2.audiences.add'), ['box' => 'entrada', 'lead_ids' => [$a->id, $b->id], 'audience_id' => $m->id])
            ->assertOk()->assertJson(['ok' => true, 'added' => 1, 'already' => 1]);
        $this->assertSame(2, $res->json('audience.members'));
        $this->assertStringContainsString('1 lead agregado a «Seguimiento albercas WhatsApp» · ahora tiene 2 miembros · 1 ya estaba', $res->json('message'));
        $row = AudienceMember::where('audience_id', $m->id)->where('lead_id', $a->id)->first();
        $this->assertSame('inbox_entrada', $row->source);
        $this->assertSame($admin->id, (int) $row->added_by);

        // Todos ya son miembros → 422 con el mensaje del diseño.
        $this->actingAs($admin)->postJson(route('admin.leads-v2.audiences.add'), ['box' => 'entrada', 'lead_ids' => [$a->id], 'audience_id' => $m->id])
            ->assertStatus(422)->assertJsonPath('message', 'No hay nada que agregar: el lead ya es miembro.');
    }

    public function test_only_leads_of_that_inbox_count(): void
    {
        $this->audOn();
        $entrada = $this->makeLead(['source' => 'whatsapp']);
        $correo = $this->makeLead(['source' => 'correo']);
        $m = $this->manual('Correos sin respuesta · diciembre');

        $res = $this->actingAs($this->makeAdmin())->postJson(route('admin.leads-v2.audiences.add'), ['box' => 'correo', 'lead_ids' => [$entrada->id, $correo->id], 'audience_id' => $m->id])
            ->assertOk()->assertJson(['added' => 1, 'skipped' => 1]);
        $this->assertSame([$correo->id], $m->members()->pluck('lead_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame('inbox_correo', $m->members()->first()->source);

        $this->actingAs($this->makeAdmin())->postJson(route('admin.leads-v2.audiences.add'), ['box' => 'correo', 'lead_ids' => [$entrada->id], 'audience_id' => $m->id])
            ->assertStatus(422);
    }

    public function test_create_new_and_add(): void
    {
        $this->audOn();
        $admin = $this->makeAdmin();
        $a = $this->makeLead();
        $b = $this->makeLead();

        $res = $this->actingAs($admin)->postJson(route('admin.leads-v2.audiences.add'), [
            'box' => 'entrada', 'lead_ids' => [$a->id, $b->id], 'new_name' => '  Seguimiento hoteles diciembre ', 'new_description' => 'Para la expo',
        ])->assertOk()->assertJson(['ok' => true, 'added' => 2]);
        $this->assertSame('Audiencia personalizada «Seguimiento hoteles diciembre» creada con 2 miembros', $res->json('message'));

        $aud = Audience::where('name', 'Seguimiento hoteles diciembre')->firstOrFail();
        $this->assertTrue($aud->isManual());
        $this->assertSame('leads', $aud->entity);
        $this->assertSame('Para la expo', $aud->description);
        $this->assertSame($admin->id, (int) $aud->created_by);
        $this->assertSame(2, $aud->members()->count());
        $this->assertSame($aud->id, $res->json('audience.id'));
    }

    public function test_duplicate_name_is_422(): void
    {
        $this->audOn();
        $lead = $this->makeLead();
        $this->manual('Expo Agua 2027');

        $this->actingAs($this->makeAdmin())->postJson(route('admin.leads-v2.audiences.add'), ['box' => 'entrada', 'lead_ids' => [$lead->id], 'new_name' => 'expo  AGUA 2027'])
            ->assertStatus(422)
            ->assertJsonPath('errors.new_name.0', 'Ya existe una audiencia con ese nombre: elígela en «Audiencia existente».');
        $this->assertSame(1, Audience::count());

        $this->actingAs($this->makeAdmin())->postJson(route('admin.leads-v2.audiences.add'), ['box' => 'entrada', 'lead_ids' => [$lead->id], 'new_name' => '   '])
            ->assertStatus(422)->assertJsonPath('message', 'Escribe el nombre de la nueva audiencia.');
    }

    public function test_dynamic_audience_is_422(): void
    {
        $this->audOn();
        $lead = $this->makeLead();
        $d = $this->dynamic('Hoteles y hospitales');

        $this->actingAs($this->makeAdmin())->postJson(route('admin.leads-v2.audiences.add'), ['box' => 'entrada', 'lead_ids' => [$lead->id], 'audience_id' => $d->id])
            ->assertStatus(422)
            ->assertJsonPath('message', '«Hoteles y hospitales» es dinámica: sus miembros salen de reglas. Elige una personalizada o crea una nueva.');
        $this->assertSame(0, AudienceMember::count());
    }

    public function test_creating_needs_audiences_create(): void
    {
        $this->audOn();
        $lead = $this->makeLead();
        $user = $this->userWith([['leads-inbox-v2', 'view'], ['leads-inbox', 'view'], ['audiences-v2', 'view'], ['audiences', 'view'], ['audiences', 'edit']]);
        $m = $this->manual('Expo');

        $this->actingAs($user)->postJson(route('admin.leads-v2.audiences.add'), ['box' => 'entrada', 'lead_ids' => [$lead->id], 'new_name' => 'Nueva'])->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.leads-v2.audiences.add'), ['box' => 'entrada', 'lead_ids' => [$lead->id], 'audience_id' => $m->id])->assertOk();
    }

    /** Tarjeta «Audiencias» de la Ficha: personalizadas donde es miembro y dinámicas cuyas reglas cumple; no las demás. */
    public function test_lead_lists_its_audiences(): void
    {
        $this->audOn();
        $lead = $this->makeLead(['source' => 'whatsapp']);
        $other = $this->makeLead(['source' => 'formulario']);
        $mine = $this->manual('Expo Agua');
        $this->manual('Ajena');
        AudienceMember::create(['audience_id' => $mine->id, 'lead_id' => $lead->id, 'source' => 'inbox_entrada']);
        $this->dynamic('De WhatsApp');
        $admin = $this->makeAdmin();

        $res = $this->actingAs($admin)->getJson(route('admin.leads-v2.audiences.lead', ['lead' => $lead->id, 'box' => 'entrada']))->assertOk();
        $this->assertSame([['Expo Agua', 'Personalizada'], ['De WhatsApp', 'Dinámica']], collect($res->json('audiences'))->map(fn ($a) => [$a['name'], $a['tipo']])->all());
        $this->assertNotEmpty($res->json('audiences.0.url'));

        $this->actingAs($admin)->getJson(route('admin.leads-v2.audiences.lead', ['lead' => $other->id, 'box' => 'entrada']))->assertOk()->assertJsonCount(0, 'audiences');
        $this->actingAs($admin)->getJson(route('admin.leads-v2.audiences.lead', ['lead' => 999999, 'box' => 'entrada']))->assertNotFound();
    }

    public function test_muestra_lo_del_cliente_ligado(): void
    {
        $this->audOn();
        $admin = $this->makeAdmin();
        $c = \App\Models\Customer::create(['first_name' => 'Rosa', 'last_name' => 'M', 'email' => 'rosa@ejemplo.test', 'status' => 'active']);
        $c->forceFill(['website' => 'https://rosa.mx/', 'channel' => 'google_organico', 'channel_manual' => true])->save();
        [$hw, $vip] = [\App\Models\Tag::create(['name' => 'Honeywell']), \App\Models\Tag::create(['name' => 'VIP'])];
        $c->tags()->attach([$hw->id, $vip->id]);
        $lead = $this->makeLead(['customer_id' => $c->id]);
        $lead->tags()->attach($vip->id);
        $otro = $this->makeLead(['contact_phone' => '4490000002']);
        [$expo, $mia] = [$this->manual('Expo'), $this->manual('Mia')];
        \App\Services\AudienceMembership::addCustomers($expo, [$c->id], 'lista_clientes', $admin);
        \App\Services\AudienceMembership::add($mia, [$lead->id], 'inbox_entrada', $admin);
        Audience::create(['name' => 'Todos', 'entity' => 'customers', 'match' => 'all', 'rules' => []]);

        $this->actingAs($admin);
        $data = fn (array $q) => $this->getJson(route('admin.leads-v2.inbox.data', ['box' => 'entrada'] + $q))->assertOk()->json();
        $d = $data(['lead' => $lead->id]);
        $s = $d['selected'];
        $this->assertSame([['VIP'], ['Honeywell']], [array_column($s['tags'], 'name'), array_column($s['custTags'], 'name')]);
        $this->assertSame(['rosa.mx', true, ''], [$s['web'], $s['webCust'], $s['contact']['website']]);
        $this->assertSame([$c->fresh()->channel_label, true], [$s['origin']['canal'], $s['origin']['canalCust']]);
        $this->assertSame(['VIP', 'Honeywell'], array_column(collect($d['rows'])->firstWhere('id', $lead->id)['tags'], 'name'));
        $this->assertSame([$lead->id], array_column($data(['tag' => $hw->id])['rows'], 'id'));
        $this->assertContains('Honeywell', array_column($d['tagOptions'], 'name'));

        // Lo del lead manda sobre lo del cliente; un lead sin cliente no cambia.
        $lead->update(['contact_website' => 'https://lead.mx']);
        $s = $data(['lead' => $lead->id])['selected'];
        $this->assertSame(['lead.mx', false], [$s['web'], $s['webCust']]);
        $s = $data(['lead' => $otro->id])['selected'];
        $this->assertSame([[], null, false], [$s['custTags'], $s['web'], $s['webCust']]);

        $auds = $this->getJson(route('admin.leads-v2.audiences.lead', ['lead' => $lead->id, 'box' => 'entrada']))->assertOk()->json('audiences');
        $this->assertSame(['Expo' => true, 'Mia' => false, 'Todos' => true], array_column($auds, 'cust', 'name'));
        $this->assertSame([], $this->getJson(route('admin.leads-v2.audiences.lead', ['lead' => $otro->id, 'box' => 'entrada']))->json('audiences'));

        // Ya está por su cliente: no se agrega dos veces.
        $opts = collect($this->getJson(route('admin.leads-v2.audiences.options', ['box' => 'entrada', 'lead_ids' => [$lead->id]]))->json('audiences'))->keyBy('name');
        $this->assertSame([$lead->id], $opts['Expo']['has']);
        $this->postJson(route('admin.leads-v2.audiences.add'), ['box' => 'entrada', 'lead_ids' => [$lead->id], 'audience_id' => $expo->id])->assertStatus(422);
        $this->postJson(route('admin.leads-v2.audiences.add'), ['box' => 'entrada', 'lead_ids' => [$lead->id, $otro->id], 'audience_id' => $expo->id])->assertOk();
        $this->assertSame(2, $expo->members()->count());
    }

    public function test_la_bandeja_clasica_muestra_lo_del_cliente_ligado(): void
    {
        $admin = $this->makeAdmin();
        $c = \App\Models\Customer::create(['first_name' => 'Ana', 'last_name' => 'Ruiz', 'email' => 'ana-' . uniqid() . '@ejemplo.test', 'company' => 'Clásica SA', 'status' => 'active']);
        $c->forceFill(['channel' => 'recomendacion'])->save();
        $tag = \App\Models\Tag::create(['name' => 'Solo del cliente', 'color' => '#16a34a']);
        $c->tags()->attach($tag->id);
        \App\Services\AudienceMembership::addCustomers($this->manual('Clientes_Clasica'), [$c->id], 'ficha_cliente', $admin);
        $lead = $this->makeLead();
        $lead->forceFill(['customer_id' => $c->id])->save();
        $otro = $this->makeLead();

        $html = $this->actingAs($admin)->get(route('admin.leads-inbox.index', ['clasica' => 1, 'lead' => $lead->id]))->assertOk()->getContent();
        $this->assertStringContainsString('lw-cust-tags', substr($html, strpos($html, 'data-sec="etiquetas"')));
        $this->assertMatchesRegularExpression('/Clientes_Clasica<\/a>.{0,60}del cliente/s', $html);
        $this->assertMatchesRegularExpression('/Llegó por<\/dt><dd>Recomendación.{0,60}del cliente/s', $html);
        $this->assertStringContainsString('tag=' . $tag->id, $html);

        $html = $this->get(route('admin.leads-inbox.index', ['clasica' => 1, 'lead' => $otro->id]))->assertOk()->getContent();
        $this->assertStringNotContainsString('Clientes_Clasica', $html);
        $this->assertStringContainsString('Sin audiencias', $html);
    }

    public function test_lead_audiences_need_the_same_permission(): void
    {
        $this->audOn();
        $lead = $this->makeLead();
        $user = $this->userWith([['leads-inbox-v2', 'view'], ['leads-inbox', 'view'], ['audiences-v2', 'view'], ['audiences', 'view']]);
        $this->actingAs($user)->getJson(route('admin.leads-v2.audiences.lead', $lead->id))->assertNotFound();
    }
}
