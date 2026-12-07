<?php

namespace Tests\Feature\Crm;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use App\Services\LeadService;
use App\Support\ContactTags;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Etiquetas reutilizables en la ficha del lead y del cliente (x-erp.tag-picker + ContactTagController). */
class ContactTagsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $this->admin = $this->makeUser($role);
    }

    private function makeUser(Role $role): User
    {
        return User::create([
            'first_name' => 'Usuario', 'last_name' => 'Test', 'position' => 'A', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ]);
    }

    /** Usuario no admin con los permisos "modulo:accion" indicados. */
    private function userWith(array $perms): User
    {
        Permission::syncFromConfig();
        $role = Role::create(['name_role' => 'Rol ' . uniqid(), 'name_role_es' => 'Rol']);
        $ids = [];
        foreach ($perms as $p) {
            [$m, $a] = explode(':', $p);
            $ids[] = Permission::where('module', $m)->where('action', $a)->value('id');
        }
        $role->permissions()->sync(array_filter($ids));

        return $this->makeUser($role);
    }

    private function lead(array $over = []): Lead
    {
        static $n = 0;
        $n++;

        return Lead::create(array_merge([
            'source' => 'manual', 'status' => 'nuevo', 'contact_name' => 'Lead ' . $n,
            'contact_phone' => '55000000' . str_pad((string) $n, 2, '0', STR_PAD_LEFT),
            'last_activity_at' => now()->subMinutes(100 - $n),
        ], $over));
    }

    private function customer(array $over = []): Customer
    {
        return Customer::create($over + [
            'first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana-' . uniqid() . '@empresa.com', 'company' => 'Empresa', 'phone' => '5512345678',
            'document_type' => 'ine', 'source' => 'admin', 'status' => 'active',
        ]);
    }

    // ── Agregar / crear / quitar ────────────────────────────────────────

    public function test_agrega_una_etiqueta_existente_al_lead(): void
    {
        $lead = $this->lead();
        $tag = Tag::create(['name' => 'Industrial', 'color' => '#2563eb']);

        $this->actingAs($this->admin)->postJson(route('admin.leads-inbox.tags.attach', $lead), ['tag_id' => $tag->id])
            ->assertOk()
            ->assertJsonPath('created', false)
            ->assertJsonPath('tags.0.name', 'Industrial');

        $this->assertSame([$tag->id], $lead->tags()->pluck('tags.id')->all());
    }

    public function test_crea_la_etiqueta_si_no_existe_con_color_automatico(): void
    {
        $lead = $this->lead();

        $res = $this->actingAs($this->admin)->postJson(route('admin.leads-inbox.tags.attach', $lead), ['name' => '   Clínica    Norte  '])
            ->assertCreated()
            ->assertJsonPath('created', true)
            ->assertJsonPath('tag.name', 'Clínica Norte');

        $tag = Tag::where('name', 'Clínica Norte')->firstOrFail();
        $this->assertContains($tag->color, ContactTags::PALETTE);
        $this->assertSame($tag->id, $res->json('tag.id'));
        $this->assertTrue($lead->tags()->where('tags.id', $tag->id)->exists());
    }

    public function test_el_nombre_se_recorta_a_40_caracteres(): void
    {
        $lead = $this->lead();
        $this->actingAs($this->admin)->postJson(route('admin.leads-inbox.tags.attach', $lead), ['name' => str_repeat('a', 60)])->assertCreated();

        $this->assertSame(40, mb_strlen(Tag::firstOrFail()->name));
    }

    public function test_no_duplica_etiquetas_ignorando_mayusculas_y_acentos(): void
    {
        $lead = $this->lead();
        $other = $this->lead();
        $vip = Tag::create(['name' => 'VIP', 'color' => '#dc2626']);
        $clinica = Tag::create(['name' => 'Clínica Norte', 'color' => '#16a34a']);

        $this->actingAs($this->admin)->postJson(route('admin.leads-inbox.tags.attach', $lead), ['name' => 'vip'])
            ->assertOk()->assertJsonPath('created', false)->assertJsonPath('tag.id', $vip->id);
        $this->actingAs($this->admin)->postJson(route('admin.leads-inbox.tags.attach', $other), ['name' => 'CLINICA norte'])
            ->assertOk()->assertJsonPath('tag.id', $clinica->id);
        // Agregarla dos veces no duplica el renglón del pivote.
        $this->actingAs($this->admin)->postJson(route('admin.leads-inbox.tags.attach', $lead), ['tag_id' => $vip->id])->assertOk();

        $this->assertSame(2, Tag::count());
        $this->assertSame(1, $lead->tags()->count());
        $this->assertSame(1, \DB::table('lead_tag')->where('lead_id', $lead->id)->count());
    }

    public function test_exige_nombre_o_etiqueta(): void
    {
        $lead = $this->lead();
        $this->actingAs($this->admin)->postJson(route('admin.leads-inbox.tags.attach', $lead), [])->assertStatus(422);
        $this->actingAs($this->admin)->postJson(route('admin.leads-inbox.tags.attach', $lead), ['name' => '   '])->assertStatus(422);
        $this->assertSame(0, Tag::count());
    }

    public function test_quita_la_etiqueta_del_lead_sin_borrarla_del_catalogo(): void
    {
        $lead = $this->lead();
        $tag = Tag::create(['name' => 'Frío', 'color' => '#0891b2']);
        $lead->tags()->attach($tag->id);

        $this->actingAs($this->admin)->deleteJson(route('admin.leads-inbox.tags.detach', [$lead, $tag]))
            ->assertOk()->assertJsonPath('tags', []);

        $this->assertSame(0, $lead->tags()->count());
        $this->assertNotNull(Tag::find($tag->id));
    }

    public function test_etiquetas_del_cliente(): void
    {
        $customer = $this->customer();
        $tag = Tag::create(['name' => 'Distribuidor', 'color' => '#7c3aed']);

        $this->actingAs($this->admin)->postJson(route('admin.clients.tags.attach', $customer->id), ['tag_id' => $tag->id])->assertOk();
        $this->actingAs($this->admin)->postJson(route('admin.clients.tags.attach', $customer->id), ['name' => 'distribuidor'])->assertOk();
        $this->actingAs($this->admin)->postJson(route('admin.clients.tags.attach', $customer->id), ['name' => 'Hotel'])->assertCreated();
        $this->actingAs($this->admin)->getJson(route('admin.clients.tags.index', $customer->id))
            ->assertOk()->assertJsonCount(2, 'tags')->assertJsonPath('tags.0.name', 'Distribuidor');

        $this->actingAs($this->admin)->deleteJson(route('admin.clients.tags.detach', [$customer->id, $tag->id]))->assertOk();
        $this->assertSame(['Hotel'], $customer->tags()->pluck('name')->all());
    }

    public function test_cambia_el_color_de_la_etiqueta(): void
    {
        $tag = Tag::create(['name' => 'VIP', 'color' => '#dc2626']);

        $this->actingAs($this->admin)->patchJson(route('admin.contact-tags.color', $tag), ['color' => '#16A34A'])->assertOk();
        $this->assertSame('#16a34a', $tag->fresh()->color);
        $this->actingAs($this->admin)->patchJson(route('admin.contact-tags.color', $tag), ['color' => 'red'])->assertStatus(422);
    }

    // ── Permisos ────────────────────────────────────────────────────────

    public function test_solo_lectura_en_la_bandeja_no_puede_editar_etiquetas_del_lead(): void
    {
        $lead = $this->lead();
        $tag = Tag::create(['name' => 'VIP', 'color' => '#dc2626']);
        $viewer = $this->userWith(['leads-inbox:view']);

        $this->actingAs($viewer)->getJson(route('admin.leads-inbox.tags.index', $lead))->assertOk();
        $this->actingAs($viewer)->postJson(route('admin.leads-inbox.tags.attach', $lead), ['tag_id' => $tag->id])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('admin.leads-inbox.tags.attach', $lead), ['name' => 'Nueva'])->assertForbidden();
        $lead->tags()->attach($tag->id);
        $this->actingAs($viewer)->deleteJson(route('admin.leads-inbox.tags.detach', [$lead, $tag]))->assertForbidden();
        $this->actingAs($viewer)->patchJson(route('admin.contact-tags.color', $tag), ['color' => '#16a34a'])->assertForbidden();

        $this->assertSame(1, Tag::count());
        $this->assertSame(1, $lead->tags()->count());
    }

    public function test_permisos_de_clientes_y_busqueda(): void
    {
        $customer = $this->customer();
        $tag = Tag::create(['name' => 'VIP', 'color' => '#dc2626']);

        $clientViewer = $this->userWith(['clients:view']);
        $this->actingAs($clientViewer)->postJson(route('admin.clients.tags.attach', $customer->id), ['tag_id' => $tag->id])->assertForbidden();
        $this->actingAs($clientViewer)->getJson(route('admin.contact-tags.search'))->assertOk(); // clients basta para buscar

        $clientEditor = $this->userWith(['clients:view', 'clients:edit']);
        $this->actingAs($clientEditor)->postJson(route('admin.clients.tags.attach', $customer->id), ['tag_id' => $tag->id])->assertOk();
        // Sin permiso de la bandeja no toca etiquetas de leads.
        $this->actingAs($clientEditor)->postJson(route('admin.leads-inbox.tags.attach', $this->lead()), ['tag_id' => $tag->id])->assertForbidden();

        $leadEditor = $this->userWith(['leads-inbox:view', 'leads-inbox:edit']);
        $this->actingAs($leadEditor)->getJson(route('admin.contact-tags.search'))->assertOk();
        $this->actingAs($leadEditor)->postJson(route('admin.clients.tags.attach', $customer->id), ['tag_id' => $tag->id])->assertForbidden();

        $nobody = $this->userWith(['deals:view']);
        $this->actingAs($nobody)->getJson(route('admin.contact-tags.search'))->assertForbidden();
    }

    // ── Búsqueda ────────────────────────────────────────────────────────

    public function test_la_busqueda_devuelve_las_etiquetas_existentes_con_su_uso(): void
    {
        $vip = Tag::create(['name' => 'VIP', 'color' => '#dc2626']);
        $clinica = Tag::create(['name' => 'Clínica', 'color' => '#16a34a']);
        Tag::create(['name' => 'Sin uso', 'color' => '#475569']);
        $this->lead()->tags()->attach($vip->id);
        $this->lead()->tags()->attach($vip->id);
        $this->customer()->tags()->attach($vip->id);
        $this->customer()->tags()->attach($clinica->id);

        $all = $this->actingAs($this->admin)->getJson(route('admin.contact-tags.search'))->assertOk()->json('tags');
        $this->assertSame(['Clínica', 'Sin uso', 'VIP'], array_column($all, 'name'));
        $byName = collect($all)->keyBy('name');
        $this->assertSame(3, $byName['VIP']['count']);
        $this->assertSame(2, $byName['VIP']['leads']);
        $this->assertSame(1, $byName['VIP']['customers']);
        $this->assertSame(0, $byName['Sin uso']['count']);

        // Sin acentos ni mayúsculas.
        $this->actingAs($this->admin)->getJson(route('admin.contact-tags.search', ['q' => 'CLINI']))
            ->assertOk()->assertJsonCount(1, 'tags')->assertJsonPath('tags.0.id', $clinica->id);
    }

    // ── Las etiquetas siguen al contacto ────────────────────────────────

    public function test_al_agregar_el_lead_como_cliente_se_copian_sus_etiquetas(): void
    {
        $r = app(LeadService::class)->captureFromEmail(['message_id' => '<' . uniqid() . '@x>', 'email' => 'carlos@sigma.com', 'name' => 'Carlos Herrera', 'subject' => 'Cotizar']);
        $lead = Lead::findOrFail($r['lead_id']);
        $a = Tag::create(['name' => 'VIP', 'color' => '#dc2626']);
        $b = Tag::create(['name' => 'Industrial', 'color' => '#2563eb']);
        $lead->tags()->attach([$a->id, $b->id]);

        $this->actingAs($this->admin)->postJson(route('admin.leads-inbox.customer.store', $lead), [
            'full_name' => 'Carlos Herrera', 'email' => 'carlos@sigma.com', 'phone' => '4421234567',
        ])->assertSuccessful();

        $customer = Customer::where('email', 'carlos@sigma.com')->firstOrFail();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $customer->tags()->pluck('tags.id')->all());
    }

    public function test_al_vincular_a_un_cliente_existente_suma_las_etiquetas_sin_quitar_las_suyas(): void
    {
        $lead = $this->lead(['contact_email' => 'otro@x.com']);
        $customer = $this->customer();
        $own = Tag::create(['name' => 'Propia', 'color' => '#475569']);
        $fromLead = Tag::create(['name' => 'Del lead', 'color' => '#2563eb']);
        $customer->tags()->attach($own->id);
        $lead->tags()->attach([$fromLead->id, $own->id]);

        $this->actingAs($this->admin)->postJson(route('admin.leads-inbox.customer.store', $lead), ['link_customer_id' => $customer->id])->assertSuccessful();

        $this->assertEqualsCanonicalizing([$own->id, $fromLead->id], $customer->tags()->pluck('tags.id')->all());
    }

    public function test_convertir_desde_la_bandeja_copia_las_etiquetas(): void
    {
        $lead = $this->lead(['contact_email' => 'conv@x.com']);
        $tag = Tag::create(['name' => 'Caliente', 'color' => '#ea580c']);
        $lead->tags()->attach($tag->id);

        $this->actingAs($this->admin)->post(route('admin.leads-inbox.convert', $lead), ['target' => 'customer'])->assertRedirect();

        $customer = Customer::findOrFail($lead->fresh()->customer_id);
        $this->assertSame([$tag->id], $customer->tags()->pluck('tags.id')->all());
    }

    // ── Vistas y filtros ────────────────────────────────────────────────

    public function test_la_ficha_del_lead_muestra_el_selector_y_la_lista_filtra_por_etiqueta(): void
    {
        $tagged = $this->lead(['contact_name' => 'Rosa Etiquetada']);
        $plain = $this->lead(['contact_name' => 'Pedro Sinetiqueta']);
        $tag = Tag::create(['name' => 'Hospital', 'color' => '#db2777']);
        $tagged->tags()->attach($tag->id);

        $html = $this->actingAs($this->admin)->get(route('admin.leads-inbox.index', ['lead' => $tagged->id]))->assertOk()->getContent();
        $this->assertStringContainsString('data-sec="etiquetas"', $html);
        $this->assertStringContainsString('Agregar etiqueta…', $html);
        $this->assertStringContainsString('data-tag-chips="lead:' . $tagged->id . '"', $html);
        $this->assertStringContainsString('Filtrar por etiqueta', $html);
        // La tarjeta de etiquetas va justo antes de la tarjeta «Lead».
        $this->assertLessThan(strpos($html, 'data-sec="lead"'), strpos($html, 'data-sec="etiquetas"'));
        $this->assertStringContainsString('Pedro Sinetiqueta', $html);

        $this->actingAs($this->admin)->get(route('admin.leads-inbox.index', ['tag' => $tag->id]))
            ->assertOk()
            ->assertSee('Rosa Etiquetada')
            ->assertDontSee('Pedro Sinetiqueta');
    }

    public function test_el_cliente_muestra_sus_etiquetas_en_la_ficha_y_en_la_lista(): void
    {
        $customer = $this->customer(['company' => 'Hotel Sol']);
        $tag = Tag::create(['name' => 'Hotelería', 'color' => '#0891b2']);
        $customer->tags()->attach($tag->id);

        $this->actingAs($this->admin)->get(route('admin.clients.information', $customer->id))
            ->assertOk()
            ->assertSee('Etiquetas')
            ->assertSee('Hotelería')
            ->assertSee('Agregar etiqueta…');

        $html = $this->actingAs($this->admin)->get(route('admin.clients.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-tag-chips="customer:' . $customer->id . '"', $html);
        $this->assertStringContainsString('data-tags=",' . $tag->id . ',"', $html);
        $this->assertStringContainsString('id="clientTagFilter"', $html);
        // Estilos y JS del selector una sola vez aunque haya chips por fila y selector en el modal.
        $this->assertSame(1, substr_count($html, 'window.ErpTagPicker = '));
        $this->assertSame(1, substr_count($html, '.tp-chips {'));
        $this->assertStringContainsString('data-tp-template=', $html);
    }
}
