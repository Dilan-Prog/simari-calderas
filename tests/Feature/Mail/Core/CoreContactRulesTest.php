<?php

namespace Tests\Feature\Mail\Core;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Mail\EmailLabel;
use App\Models\Mail\EmailRule;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Mail\ContactMatcher;

class CoreContactRulesTest extends CoreTestCase
{
    private function customer(array $over = []): Customer
    {
        return Customer::create($over + [
            'first_name' => 'Carlos', 'last_name' => 'Herrera', 'email' => 'carlos@sigma-industrial.com', 'phone' => '5555555555',
            'document_type' => 'RFC', 'status' => 'active', 'source' => 'test', 'company' => 'Sigma Industrial',
        ]);
    }

    public function test_match_por_correo_exacto_y_dominio(): void
    {
        $c = $this->customer();
        $s = Supplier::create(['company_name' => 'Proveedora', 'contact_name' => 'María', 'email' => 'ventas@proveedora.mx', 'status' => 'active']);
        $u = User::factory()->create(['email' => 'fernanda@equiterm.test']);
        $l = Lead::create(['source' => 'correo', 'status' => 'nuevo', 'contact_name' => 'Ana', 'contact_email' => 'ana@nueva.com']);
        $cm = new ContactMatcher();

        $this->assertSame(['customer_id' => $c->id, 'supplier_id' => null, 'lead_id' => null, 'category' => 'cliente'], $cm->match('CARLOS@sigma-industrial.com'));
        $this->assertSame($c->id, $cm->match('otro@sigma-industrial.com')['customer_id']); // por dominio
        $this->assertSame($s->id, $cm->match('ventas@proveedora.mx')['supplier_id']);
        $this->assertSame('proveedor', $cm->match('compras@proveedora.mx')['category']);
        $this->assertSame('interno', $cm->match($u->email)['category']);
        $this->assertSame(['customer_id' => null, 'supplier_id' => null, 'lead_id' => $l->id, 'category' => 'lead'], $cm->match('ana@nueva.com'));
        $this->assertNull($cm->match('x@gmail.com')['category']);
    }

    public function test_dominio_publico_no_liga(): void
    {
        $this->customer(['email' => 'juan@gmail.com']);
        $this->assertNull((new ContactMatcher())->match('pedro@gmail.com')['customer_id']);
    }

    public function test_importar_liga_el_hilo_al_cliente(): void
    {
        $c = $this->customer();
        $a = $this->account();
        $m = $this->import($a, $this->folder($a), $this->fixture('plain.eml'), 1);

        $this->assertSame($c->id, $m->thread->customer_id);
        $this->assertSame('cliente', $m->thread->category);
    }

    public function test_busqueda_para_autocompletar(): void
    {
        $this->customer();
        Supplier::create(['company_name' => 'Carbones del Norte', 'contact_name' => 'Luis', 'email' => 'luis@carbones.mx', 'status' => 'active']);
        Lead::create(['source' => 'correo', 'status' => 'nuevo', 'contact_name' => 'Carla Díaz', 'contact_email' => 'carla@lead.com']);
        $a = $this->account();
        $this->import($a, $this->folder($a, 'sent'), $this->fixture('sent.eml'), 1); // destinatario carlos@ ya es cliente
        $this->import($a, $this->folder($a), str_replace('carlos@sigma-industrial.com', 'carmen@desconocida.com', $this->fixture('outlook-re.eml')), 1);

        $r = (new ContactMatcher())->search('car');
        $emails = array_column($r, 'email');

        $this->assertContains('carlos@sigma-industrial.com', $emails);
        $this->assertContains('carla@lead.com', $emails);
        $this->assertContains('carmen@desconocida.com', $emails);
        $this->assertContains('luis@carbones.mx', $emails);
        $this->assertSame(1, count(array_keys($emails, 'carlos@sigma-industrial.com'))); // deduplicado
        $byEmail = array_column($r, null, 'email');
        $this->assertSame('cliente', $byEmail['carlos@sigma-industrial.com']['type']);
        $this->assertSame('contacto', $byEmail['carmen@desconocida.com']['type']);

        $exact = (new ContactMatcher())->search('luis@carbones.mx');
        $this->assertSame('luis@carbones.mx', $exact[0]['email']);
        $this->assertSame('proveedor', $exact[0]['type']);
    }

    public function test_reglas_aplican_acciones_por_prioridad_y_stop(): void
    {
        $u = User::factory()->create();
        EmailRule::create(['name' => 'Proveedora', 'priority' => 10, 'stop_processing' => true,
            'conditions' => [['field' => 'from_domain', 'op' => 'equals', 'value' => 'PROVEEDORA.MX'], ['field' => 'subject', 'op' => 'contains', 'value' => 'lista de precios']],
            'actions' => [['type' => 'label', 'value' => 'Precios'], ['type' => 'category', 'value' => 'proveedor'], ['type' => 'assign', 'value' => $u->id],
                ['type' => 'mark_read'], ['type' => 'star'], ['type' => 'ignore_intake']]]);
        EmailRule::create(['name' => 'Nunca', 'priority' => 20, 'conditions' => [['field' => 'body', 'op' => 'contains', 'value' => 'precios']],
            'actions' => [['type' => 'label', 'value' => 'No debe']]]);
        EmailRule::create(['name' => 'Inactiva', 'is_active' => false, 'priority' => 1, 'conditions' => [['field' => 'from', 'op' => 'contains', 'value' => 'proveedora']],
            'actions' => [['type' => 'category', 'value' => 'spam']]]);

        $a = $this->account();
        $m = $this->import($a, $this->folder($a), $this->fixture('html-inline-pdf.eml'), 1);
        $t = $m->thread->fresh();

        $this->assertSame(['Precios'], $t->labels->pluck('name')->all());
        $this->assertSame('proveedor', $t->category);
        $this->assertSame($u->id, $t->assigned_to);
        $this->assertTrue($t->is_starred);
        $this->assertTrue($m->fresh()->is_read);
        $this->assertSame(0, $t->unread_count);
        $this->assertFalse(EmailLabel::where('name', 'No debe')->exists());
    }

    public function test_condiciones_sin_acentos_ni_mayusculas(): void
    {
        $label = EmailLabel::create(['name' => 'Calentadores']);
        EmailRule::create(['name' => 'Acentos', 'conditions' => [['field' => 'subject', 'op' => 'starts_with', 'value' => 'INFORMACION DE']],
            'actions' => [['type' => 'label', 'value' => $label->id]]]);
        $a = $this->account();
        $m = $this->import($a, $this->folder($a), $this->fixture('iso-8859-1.eml'), 1);

        $this->assertSame([$label->id], $m->thread->labels->pluck('id')->all());
    }
}
