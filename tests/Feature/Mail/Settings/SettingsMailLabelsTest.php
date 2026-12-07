<?php

namespace Tests\Feature\Mail\Settings;

use App\Models\Mail\EmailLabel;
use App\Models\Mail\EmailThread;
use Illuminate\Support\Facades\DB;

class SettingsMailLabelsTest extends MailSettingsTestCase
{
    public function test_crud_de_etiquetas(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.integrations.mail-labels.store'), ['name' => ' Urgente ', 'color' => '#FF0000', 'sort_order' => 5, '_panel' => 'mail-imap', '_tab' => 'etiquetas'])
            ->assertRedirect(route('admin.integrations.index', ['panel' => 'mail-imap', 'tab' => 'etiquetas']))
            ->assertSessionHas('success');

        $label = EmailLabel::firstOrFail();
        $this->assertSame('Urgente', $label->name);
        $this->assertSame('#ff0000', $label->color);
        $this->assertSame(5, (int) $label->sort_order);

        // Duplicado y color inválido.
        $this->actingAs($admin)
            ->post(route('admin.integrations.mail-labels.store'), ['name' => 'Urgente', 'color' => 'rojo'])
            ->assertSessionHasErrors(['name' => 'Ya existe una etiqueta con ese nombre.', 'color' => 'El color debe tener formato #RRGGBB.']);

        $this->actingAs($admin)
            ->put(route('admin.integrations.mail-labels.update', $label), ['name' => 'Muy urgente', 'color' => '#00ff00', 'sort_order' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('Muy urgente', $label->fresh()->name);

        // Se muestra con su conteo de conversaciones.
        $account = $this->account();
        $thread = EmailThread::create(['account_id' => $account->id, 'subject' => 'Hola']);
        $label->threads()->attach($thread->id);

        $this->actingAs($admin)->get(route('admin.integrations.index'))->assertOk()->assertSee('Muy urgente');

        // Eliminar la quita de las conversaciones, sin borrar la conversación.
        $this->actingAs($admin)
            ->delete(route('admin.integrations.mail-labels.destroy', $label))
            ->assertSessionHas('success');
        $this->assertSame(0, EmailLabel::count());
        $this->assertSame(0, DB::table('email_label_thread')->count());
        $this->assertNotNull($thread->fresh());
    }

    public function test_etiquetas_requieren_permiso_de_edicion(): void
    {
        $user = $this->userWithRole('Lectura', [['settings', 'view']]);

        $this->actingAs($user)
            ->postJson(route('admin.integrations.mail-labels.store'), ['name' => 'X', 'color' => '#000000'])
            ->assertForbidden();
        $this->assertSame(0, EmailLabel::count());
    }
}
