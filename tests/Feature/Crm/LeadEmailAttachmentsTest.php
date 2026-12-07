<?php

namespace Tests\Feature\Crm;

use App\Models\Lead;
use App\Models\LeadInboundEmail;
use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailAttachment;
use App\Models\Mail\EmailFolder;
use App\Models\Mail\EmailMessage;
use App\Models\Role;
use App\Models\User;
use App\Services\Mail\AttachmentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Los correos que entran por N8N solo traen texto; los adjuntos los guarda la
 * Gestión de correos (IMAP). La bandeja de leads los muestra cruzando por Message-ID.
 */
class LeadEmailAttachmentsTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador',
            'phone' => '5555555555', 'email' => 'admin-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active', 'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }

    public function test_el_lead_muestra_y_descarga_los_adjuntos_del_correo(): void
    {
        $lead = Lead::create(['source' => 'correo', 'contact_name' => 'Cynthia', 'contact_email' => 'cliente@vallyava.com', 'status' => 'nuevo']);
        $other = Lead::create(['source' => 'correo', 'contact_name' => 'Otro', 'contact_email' => 'otro@x.com', 'status' => 'nuevo']);
        // N8N guarda el Message-ID con <>.
        LeadInboundEmail::create(['message_id' => '<abc-123@vallyava.com>', 'lead_id' => $lead->id, 'from_email' => 'cliente@vallyava.com', 'subject' => 'RE: autorización', 'excerpt' => 'Anexo comprobante de pago', 'received_at' => now()]);

        $account = EmailAccount::create(['name' => 'Admin', 'email' => 'administracion@equiterm.test', 'username' => 'administracion@equiterm.test', 'password' => 'x']);
        $folder = EmailFolder::create(['account_id' => $account->id, 'path' => 'INBOX', 'name' => 'INBOX', 'role' => 'inbox']);
        $msg = new EmailMessage(['account_id' => $account->id, 'folder_id' => $folder->id, 'uid' => 7, 'from_email' => 'cliente@vallyava.com', 'subject' => 'RE: autorización', 'has_attachments' => true, 'sent_at' => now()]);
        $msg->setMessageIdValue('<abc-123@vallyava.com>');
        $msg->save();
        $path = app(AttachmentStore::class)->put('%PDF-1.4 comprobante', 'comprobante de pago.pdf', $msg->id);
        $att = EmailAttachment::create(['message_id' => $msg->id, 'filename' => 'comprobante de pago.pdf', 'mime' => 'application/pdf', 'size' => 20, 'path' => $path]);

        $admin = $this->adminUser();

        $this->actingAs($admin)->get(route('admin.leads-inbox.index', ['lead' => $lead->id, 'inbox' => 'correo']))
            ->assertOk()
            ->assertSee('comprobante de pago.pdf')
            ->assertSee(route('admin.leads-inbox.email.attachment', [$lead->id, $att->id]), false);

        $this->actingAs($admin)->get(route('admin.leads-inbox.email.attachment', [$lead->id, $att->id]))->assertOk();
        // Desde otro lead no se puede descargar.
        $this->actingAs($admin)->get(route('admin.leads-inbox.email.attachment', [$other->id, $att->id]))->assertNotFound();
    }
}
