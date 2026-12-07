<?php

namespace Tests\Feature\Mail\Settings;

use App\Http\Controllers\Backend\Integrations\MailRuleController;
use App\Models\Customer;
use App\Models\Mail\EmailLabel;
use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailRule;
use App\Models\Mail\EmailThread;

class SettingsMailRulesTest extends MailSettingsTestCase
{
    private function customer(): Customer
    {
        return Customer::create([
            'first_name' => 'Ana', 'last_name' => 'Diaz', 'email' => 'ana@acme.com', 'phone' => '1', 'password_hash' => 'x',
            'document_type' => 'RFC', 'document_numer' => 'X', 'birth_date' => '1990-01-01', 'status' => 'active', 'source' => 'web', 'company' => 'ACME',
        ]);
    }

    public function test_crear_editar_activar_y_eliminar_regla(): void
    {
        $admin = $this->admin();
        $label = EmailLabel::create(['name' => 'Proveedores', 'color' => '#123456']);
        $customer = $this->customer();

        $this->actingAs($admin)
            ->post(route('admin.integrations.mail-rules.store'), [
                'name'            => 'ACME',
                'priority'        => 5,
                'is_active'       => '1',
                'stop_processing' => '1',
                'conditions'      => [['field' => 'from_domain', 'op' => 'equals', 'value' => ' acme.com ']],
                'actions'         => [
                    ['type' => 'label', 'value' => (string) $label->id],
                    ['type' => 'category', 'value' => 'cliente'],
                    ['type' => 'assign', 'value' => (string) $admin->id],
                    ['type' => 'link_customer', 'value' => (string) $customer->id],
                    ['type' => 'mark_read', 'value' => 'loquesea'],
                ],
                '_panel' => 'mail-imap', '_tab' => 'reglas',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.integrations.index', ['panel' => 'mail-imap', 'tab' => 'reglas']));

        $rule = EmailRule::firstOrFail();
        $this->assertSame(5, $rule->priority);
        $this->assertTrue($rule->stop_processing);
        $this->assertSame([['field' => 'from_domain', 'op' => 'equals', 'value' => 'acme.com']], $rule->conditions);
        $this->assertSame([
            ['type' => 'label', 'value' => $label->id],
            ['type' => 'category', 'value' => 'cliente'],
            ['type' => 'assign', 'value' => $admin->id],
            ['type' => 'link_customer', 'value' => $customer->id],
            ['type' => 'mark_read', 'value' => null],
        ], $rule->actions);

        // La lista la muestra con nombres legibles.
        $this->actingAs($admin)->get(route('admin.integrations.index'))
            ->assertOk()->assertSee('ACME')->assertSee('Agregar etiqueta: Proveedores')->assertSee('Clasificar como: Cliente');

        $this->actingAs($admin)
            ->put(route('admin.integrations.mail-rules.update', $rule), [
                'name' => 'ACME 2', 'priority' => 7, 'is_active' => '1',
                'conditions' => [['field' => 'subject', 'op' => 'contains', 'value' => 'pedido']],
                'actions' => [['type' => 'ignore_intake', 'value' => '']],
            ])
            ->assertSessionHasNoErrors();
        $rule->refresh();
        $this->assertSame('ACME 2', $rule->name);
        $this->assertFalse($rule->stop_processing);
        $this->assertSame([['type' => 'ignore_intake', 'value' => null]], $rule->actions);

        $this->actingAs($admin)
            ->patchJson(route('admin.integrations.mail-rules.toggle', $rule), ['is_active' => '0'])
            ->assertOk()->assertJson(['ok' => true, 'is_active' => false]);
        $this->assertFalse($rule->fresh()->is_active);

        $this->actingAs($admin)->delete(route('admin.integrations.mail-rules.destroy', $rule))->assertSessionHas('success');
        $this->assertSame(0, EmailRule::count());
    }

    public function test_validacion_de_reglas(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.integrations.mail-rules.store'), [
                'name'       => '',
                'conditions' => [['field' => 'cc', 'op' => 'regex', 'value' => '']],
                'actions'    => [
                    ['type' => 'label', 'value' => '999'],
                    ['type' => 'category', 'value' => 'inventada'],
                    ['type' => 'borrar_todo', 'value' => null],
                ],
            ])
            ->assertSessionHasErrors([
                'name'                => 'Escribe el nombre de la regla.',
                'conditions.0.field'  => 'Hay una condición con un campo no válido.',
                'conditions.0.op'     => 'Hay una condición con un operador no válido.',
                'conditions.0.value'  => 'Escribe el valor de cada condición.',
                'actions.2.type'      => 'Hay una acción no válida.',
            ]);

        $this->actingAs($this->admin())
            ->post(route('admin.integrations.mail-rules.store'), [
                'name'       => 'X',
                'conditions' => [['field' => 'from', 'op' => 'contains', 'value' => 'a']],
                'actions'    => [['type' => 'label', 'value' => '999'], ['type' => 'category', 'value' => 'inventada']],
            ])
            ->assertSessionHasErrors([
                'actions.0.value' => 'En la acción 1 elige una etiqueta de la lista.',
                'actions.1.value' => 'En la acción 2 elige una categoría de la lista.',
            ]);

        $this->actingAs($this->admin())
            ->post(route('admin.integrations.mail-rules.store'), ['name' => 'Sin nada'])
            ->assertSessionHasErrors(['conditions' => 'Agrega al menos una condición.', 'actions' => 'Agrega al menos una acción.']);

        $this->assertSame(0, EmailRule::count());
    }

    public function test_sugerencias_no_se_crean_solas(): void
    {
        $this->actingAs($this->admin())->get(route('admin.integrations.index'))
            ->assertOk()->assertSee('Sugerencias')->assertSee('Notificaciones automáticas (no-reply)');

        $this->assertSame(0, EmailRule::count());
    }

    public function test_reglas_requieren_permiso_de_edicion(): void
    {
        $this->actingAs($this->userWithRole('Lectura', [['settings', 'view']]))
            ->postJson(route('admin.integrations.mail-rules.store'), ['name' => 'X'])
            ->assertForbidden();
    }

    public function test_aplicar_a_correos_existentes_usa_el_motor(): void
    {
        $account = $this->account();
        $thread = EmailThread::create(['account_id' => $account->id, 'subject' => 'Hola']);
        foreach ([1, 2, 3] as $i) {
            EmailMessage::create(['account_id' => $account->id, 'thread_id' => $thread->id, 'subject' => "M{$i}", 'from_email' => "x{$i}@acme.com"]);
        }
        EmailMessage::create(['account_id' => $account->id, 'thread_id' => null, 'subject' => 'Sin hilo']);

        $engine = new class {
            public array $seen = [];

            public function apply(EmailMessage $m, EmailThread $t): array
            {
                $this->seen[] = $m->id;

                return ['rules' => $m->subject === 'M2' ? [1] : [], 'applied' => [], 'ignore_intake' => false];
            }
        };
        $this->app->instance(MailRuleController::ENGINE, $engine);

        $this->actingAs($this->admin())
            ->postJson(route('admin.integrations.mail-rules.apply'))
            ->assertOk()
            ->assertJson(['ok' => true, 'processed' => 3, 'matched' => 1, 'errors' => 0]);

        $this->assertCount(3, $engine->seen);
    }

    public function test_buscar_clientes_para_ligar(): void
    {
        $customer = $this->customer();

        $this->actingAs($this->admin())
            ->getJson(route('admin.integrations.mail-rules.lookup', ['type' => 'customer', 'q' => 'acm']))
            ->assertOk()
            ->assertJsonFragment(['id' => $customer->id, 'label' => 'ACME · Ana Diaz · ana@acme.com']);

        $this->actingAs($this->admin())
            ->getJson(route('admin.integrations.mail-rules.lookup', ['type' => 'nada', 'q' => 'acm']))
            ->assertOk()->assertExactJson([]);
    }
}
