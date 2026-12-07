<?php

namespace Tests\Feature\Quotes;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Quote;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Services\QuoteFollowUpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuoteFollowUpServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $this->admin = $this->user($role, 'Admin');
        $this->seller = $this->user($role, 'Clelia');

        $deals = Pipeline::create(['name' => 'Ventas General', 'channel' => 'deals', 'is_default' => true, 'is_active' => true]);
        PipelineStage::create(['pipeline_id' => $deals->id, 'name' => 'Prospecto', 'slug' => 'prospecto', 'order' => 0]);

        $wa = Pipeline::create(['name' => 'Embudo de Venta', 'channel' => 'whatsapp', 'is_default' => true, 'is_active' => true]);
        foreach (['Prospectos', 'No Calificado', 'Cliente Calificado', 'Cliente Cotizado'] as $i => $n) {
            PipelineStage::create(['pipeline_id' => $wa->id, 'name' => $n, 'slug' => 's' . $i, 'order' => $i]);
        }
        PipelineStage::create(['pipeline_id' => $wa->id, 'name' => 'Venta Cerrada', 'slug' => 'won', 'order' => 5, 'is_won' => true]);
    }

    private function user(Role $role, string $name): User
    {
        return User::create([
            'first_name' => $name, 'last_name' => 'Test', 'position' => 'A', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ]);
    }

    private function customer(): Customer
    {
        return Customer::create([
            'first_name' => 'Juan', 'last_name' => 'Cortez', 'email' => 'juan@vallcuatro.mx', 'company' => 'Vallcuatro', 'phone' => '4421234567',
            'document_type' => 'ine', 'source' => 'admin', 'status' => 'active',
        ]);
    }

    private function quote(array $over = []): Quote
    {
        return Quote::create($over + [
            'quote_number' => 'COT-2026-' . random_int(1000, 9999), 'status' => 'sent', 'created_by_user_id' => $this->seller->id,
            'total' => 18936.62, 'currency' => 'MXN', 'valid_until' => now()->addDays(20)->toDateString(),
            'guest_name' => 'Cliente', 'guest_email' => 'sin-correo-' . uniqid() . '@example.test',
        ]);
    }

    public function test_crea_lead_negocio_y_tarea_para_cotizacion_de_cliente(): void
    {
        $customer = $this->customer();
        $quote = $this->quote(['customer_id' => $customer->id]);

        $r = app(QuoteFollowUpService::class)->followUp($quote, $this->admin);

        $this->assertTrue($r['created']);
        $lead = $r['lead'];
        $this->assertSame('cotizacion', $lead->source);
        $this->assertSame($customer->id, $lead->customer_id);
        $this->assertSame($this->seller->id, $lead->assigned_to);
        $this->assertSame('Vallcuatro', $lead->contact_company);
        $this->assertSame($lead->id, $quote->fresh()->lead_id);

        $this->assertNotNull($r['deal']);
        $this->assertTrue($r['deal']->quotes()->whereKey($quote->id)->exists());
        $this->assertSame($lead->id, (int) $r['deal']->lead_id);
        $this->assertEquals(18936.62, (float) $r['deal']->fresh()->amount);

        $task = Task::where('taskable_type', Lead::class)->where('taskable_id', $lead->id)->sole();
        $this->assertStringContainsString($quote->quote_number, $task->title);
        $this->assertSame($this->seller->id, $task->assigned_to);
        $this->assertTrue($task->due_at->isSameDay(now()->addDays(3)));

        $this->assertSame('Cliente Cotizado', PipelineStage::find($lead->fresh()->pipeline_stage_id)?->name);
    }

    public function test_es_idempotente_y_reutiliza_el_lead_abierto_del_cliente(): void
    {
        $customer = $this->customer();
        $existing = Lead::create(['source' => 'whatsapp', 'status' => 'contactado', 'contact_name' => 'Juan', 'customer_id' => $customer->id]);
        $quote = $this->quote(['customer_id' => $customer->id]);
        $svc = app(QuoteFollowUpService::class);

        $first = $svc->followUp($quote, $this->admin);
        $second = $svc->followUp($quote->fresh(), $this->admin);

        $this->assertSame($existing->id, $first['lead']->id);
        $this->assertSame('whatsapp', $first['lead']->source);
        $this->assertFalse($second['created']);
        $this->assertSame($existing->id, $second['lead']->id);
        $this->assertSame(1, Task::where('taskable_id', $existing->id)->where('title', 'like', 'Dar seguimiento%')->count());
        $this->assertSame(1, $quote->deals()->count());
    }

    public function test_invitado_sin_cliente_crea_solo_el_lead_y_la_tarea(): void
    {
        $quote = $this->quote(['guest_name' => 'Ana Prieto', 'guest_email' => 'Ana@Golf.mx', 'guest_phone' => '449 123 4567', 'guest_company' => 'Club de Golf']);

        $r = app(QuoteFollowUpService::class)->followUp($quote, $this->admin);

        $this->assertNull($r['deal']);
        $this->assertSame('ana@golf.mx', $r['lead']->contact_email);
        $this->assertSame('Club de Golf', $r['lead']->contact_company);
        $this->assertNull($r['lead']->customer_id);
        $this->assertSame(1, Task::where('taskable_id', $r['lead']->id)->count());
    }

    public function test_cotizaciones_del_lead_por_cliente_correo_y_telefono(): void
    {
        $customer = $this->customer();
        $lead = Lead::create(['source' => 'manual', 'status' => 'nuevo', 'customer_id' => $customer->id, 'contact_email' => 'juan@vallcuatro.mx', 'phone_normalized' => '+524491112233']);
        $mine = $this->quote(['customer_id' => $customer->id]);
        $guestMail = $this->quote(['guest_email' => 'JUAN@vallcuatro.mx']);
        $guestPhone = $this->quote(['guest_phone' => '(449) 111-2233']);
        $other = $this->quote(['guest_email' => 'otro@x.mx']);

        $ids = app(QuoteFollowUpService::class)->quotesForLead($lead)->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$mine->id, $guestMail->id, $guestPhone->id], $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_ruta_redirige_a_la_ficha_del_lead(): void
    {
        $quote = $this->quote(['customer_id' => $this->customer()->id]);

        $this->actingAs($this->admin)->post(route('admin.quotes.follow-up', $quote))
            ->assertRedirect()
            ->assertSessionHas('success');

        $lead = Lead::findOrFail($quote->fresh()->lead_id);
        $this->actingAs($this->admin)->postJson(route('admin.quotes.follow-up', $quote))
            ->assertOk()->assertJsonPath('created', false)
            ->assertJsonPath('lead_url', route('admin.leads-inbox.index', ['lead' => $lead->id, 'inbox' => 'entrada']));
    }
}
