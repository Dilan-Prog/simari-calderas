<?php

namespace Tests\Feature\QuotesV2;

use App\Models\Role;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Interruptor ui.sap_quotes + permiso quotes-v2 y vista predeterminada ui.sap_quotes_default. */
class SwitchTest extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_apagado_da_404_y_la_clasica_sigue(): void
    {
        Setting::set('ui.sap_quotes', '0');
        $admin = $this->makeAdmin();
        $q = $this->makeQuote([], $admin);
        $this->actingAs($admin)->get(route('admin.quotes-v2.index'))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.quotes-v2.show', $q))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.quotes.index'))->assertOk();
    }

    public function test_encendido_el_administrador_entra_a_todas_las_pantallas(): void
    {
        $this->enableQuotesV2();
        $admin = $this->makeAdmin();
        $q = $this->makeQuote([], $admin);
        $this->actingAs($admin)->get(route('admin.quotes-v2.index'))->assertOk()->assertSee('Índice de cotizaciones');
        $this->actingAs($admin)->get(route('admin.quotes-v2.create'))->assertOk()->assertSee('Datos de cabecera');
        $this->actingAs($admin)->get(route('admin.quotes-v2.show', $q))->assertOk()->assertSee($q->quote_number);
        $this->actingAs($admin)->get(route('admin.quotes-v2.edit', $q))->assertOk()->assertSee($q->quote_number);
    }

    public function test_un_rol_sin_quotes_v2_no_entra_y_con_el_si(): void
    {
        $this->enableQuotesV2();
        $role = Role::create(['name_role' => 'Vendedor', 'name_role_es' => 'Vendedor']);
        $this->grant($role, 'quotes', ['view']);
        $u = $this->makeUser($role);
        $this->actingAs($u)->get(route('admin.quotes-v2.index'))->assertNotFound();

        $this->grant($role, 'quotes-v2', ['view']);
        $this->actingAs($u->fresh())->get(route('admin.quotes-v2.index'))->assertOk();
        // Sin permiso de crear, «Crear» no abre (el middleware de permisos regresa con aviso).
        $this->actingAs($u->fresh())->get(route('admin.quotes-v2.create'))->assertRedirect();
    }

    public function test_predeterminada_redirige_las_clasicas_y_clasica_1_se_queda(): void
    {
        $this->enableQuotesV2(true);
        $admin = $this->makeAdmin();
        $q = $this->makeQuote([], $admin);

        $this->actingAs($admin)->get(route('admin.quotes.index'))->assertRedirect(route('admin.quotes-v2.index'));
        $this->actingAs($admin)->get(route('admin.quotes.create'))->assertRedirect(route('admin.quotes-v2.create'));
        $this->actingAs($admin)->get(route('admin.quotes.show', $q))->assertRedirect(route('admin.quotes-v2.show', $q));
        $this->actingAs($admin)->get(route('admin.quotes.edit', $q))->assertRedirect(route('admin.quotes-v2.edit', $q));

        $this->actingAs($admin)->get(route('admin.quotes.index', ['clasica' => 1]))->assertOk();
        $this->actingAs($admin)->get(route('admin.quotes.show', $q))->assertOk();
        // El modo incrustado (modal de la Bandeja/Negocios) nunca redirige.
        $this->withSession([])->actingAs($admin)->get(route('admin.quotes.create', ['embed' => 1]))->assertOk();
    }

    public function test_solo_v2_hace_predeterminada_la_vista_nueva_sin_el_interruptor_default(): void
    {
        $this->enableQuotesV2(false);
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.quotes.create'))->assertOk(); // sin solo v2: la clásica sigue
        // Setting guarda un caché estático por proceso: se apaga al final aunque falle, para no afectar a las pruebas clásicas.
        \App\Models\Setting::set('ui.sap_nav_only_v2', '1');
        try {
            $this->assertTrue(\App\Support\SapQuotesUi::defaultOn());
            $this->actingAs($admin)->get(route('admin.quotes.create', ['delivery_date' => '2027-01-15', 'from_lead' => 7]))
                ->assertRedirect(route('admin.quotes-v2.create', ['from_lead' => 7, 'delivery_date' => '2027-01-15']));
        } finally {
            \App\Models\Setting::set('ui.sap_nav_only_v2', '0');
        }
    }

    public function test_crear_acepta_tiempo_de_entrega_y_vigencia_prellenados_y_editables(): void
    {
        // Contrato del Embudo «Crear cotización»: ?delivery_date=aaaa-mm-dd&validity_days=n (o ?valid_until=DD/MM/AAAA).
        $this->enableQuotesV2(true);
        $admin = $this->makeAdmin();
        $params = ['customer_id' => 5, 'delivery_date' => today()->addDays(20)->toDateString(), 'validity_days' => 45];
        $this->actingAs($admin)->get(route('admin.quotes.create', $params))->assertRedirect(route('admin.quotes-v2.create', $params));

        $doc = $this->actingAs($admin)->get(route('admin.quotes-v2.create', ['delivery_date' => today()->addDays(20)->toDateString(), 'validity_days' => 45]))->assertOk()
            ->assertSee(\App\Support\SapDate::d(today()->addDays(20)))
            ->assertSee(\App\Support\SapDate::d(today()->addDays(45)))
            ->viewData('doc');
        $this->assertSame(today()->addDays(20)->toDateString(), $doc['quote']['delivery_date']);
        $this->assertSame(today()->addDays(45)->toDateString(), $doc['quote']['valid_until']);
        $this->assertTrue($doc['quote']['editable']); // siguen editables en la cotización
        $html = $this->actingAs($admin)->get(route('admin.quotes-v2.create'))->getContent();
        $this->assertDoesNotMatchRegularExpression('/data-name="delivery_date"[^>]*sap-dp--disabled|id="qd-lead"[^>]*disabled/', $html);

        // valid_until DD/MM/AAAA manda sobre validity_days; fechas pasadas o inválidas se ignoran (queda hoy + 30).
        $fut = today()->addDays(10);
        $q = $this->actingAs($admin)->get(route('admin.quotes-v2.create', ['valid_until' => $fut->format('d/m/Y'), 'validity_days' => 90]))->viewData('doc')['quote'];
        $this->assertSame($fut->toDateString(), $q['valid_until']);
        foreach ([['valid_until' => today()->subDay()->format('d/m/Y')], ['valid_until' => '31/02/2027'], ['validity_days' => 999]] as $bad) {
            $q = $this->actingAs($admin)->get(route('admin.quotes-v2.create', $bad))->assertOk()->viewData('doc')['quote'];
            $this->assertArrayNotHasKey('valid_until', $q);
        }
    }

    public function test_el_menu_lleva_a_la_vista_nueva_solo_con_el_interruptor(): void
    {
        $admin = $this->makeAdmin();
        Setting::set('ui.sap_quotes', '0');
        $this->assertFalse(\App\Support\SapQuotesUi::enabled($admin));
        $this->enableQuotesV2();
        $this->assertTrue(\App\Support\SapQuotesUi::enabled($admin));
    }

    public function test_recorrido_en_la_hoja_y_en_el_documento(): void
    {
        $admin = $this->makeAdmin();
        $q = $this->makeQuote([], $admin);
        $this->actingAs($admin);
        $urls = [route('admin.quotes-v2.index') => 'Seguir en Crear', route('admin.quotes-v2.create') => 'Guardar borrador', route('admin.quotes-v2.show', $q) => 'La cotización', route('admin.quotes-v2.edit', $q) => 'Cambiar estado'];
        foreach ($urls as $url => $text) {
            $html = $this->get($url)->assertOk()->assertSeeInOrder(['data-sap-tour', 'id="eqNotifBtn"', 'id="sapTourData"', $text], false)->getContent();
            // Cada pestaña del documento tiene su paso.
            preg_match_all('/data-qd-panel="([a-z]+)"/', $html, $panels);
            preg_match('/id="sapTourData">(.*?)<\/script>/s', $html, $m);
            $sels = array_column(json_decode($m[1], true)['steps'], 'sel');
            foreach (array_unique($panels[1]) as $panel) {
                $this->assertContains('[data-qd-panel="' . $panel . '"]', $sels);
            }
        }
    }
}
