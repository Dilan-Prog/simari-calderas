<?php

namespace Tests\Feature\Mail\Send;

use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailAttachment;
use App\Models\Mail\EmailFolder;
use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use App\Models\Role;
use App\Models\User;
use App\Services\Mail\Contracts\ImapGateway;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * Base de pruebas de envío / borradores / acciones IMAP: SMTP con transporte «array»
 * (mail.mailbox_transport) e IMAP falso (FakeImapGateway). Nunca toca servidores reales.
 */
abstract class SendTestCase extends TestCase
{
    use RefreshDatabase;

    protected FakeImapGateway $imap;

    protected EmailAccount $account;

    protected User $user;

    /** @var array<string,EmailFolder> por rol */
    protected array $folders = [];

    private string $uploads;

    protected function setUp(): void
    {
        parent::setUp();

        $this->uploads = storage_path('framework/testing/mail-send-' . uniqid());
        config([
            'uploads.base_path'      => $this->uploads,
            'mail.mailbox_transport' => 'array',
            'app.timezone'           => 'America/Mexico_City',
        ]);
        Cache::flush();

        $this->imap = new FakeImapGateway();
        $this->app->instance(ImapGateway::class, $this->imap);

        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $this->user = User::create([
            'first_name' => 'Laura', 'last_name' => 'Mendoza', 'position' => 'Administrador',
            'phone' => '5555555555', 'email' => 'u-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -10)), 'role_id' => $role->id,
        ]);

        $this->account = EmailAccount::create([
            'name'           => 'Administración',
            'email'          => 'administracion@equiterm.test',
            'from_name'      => 'Equiterm Industries',
            'username'       => 'administracion@equiterm.test',
            'password'       => 'secreta-123',
            'signature_html' => '<p>Saludos,<br>Equipo Equiterm</p>',
        ])->refresh(); // con los valores por omisión de la BD (hosts, puertos, is_active)
        foreach (['inbox' => 'INBOX', 'sent' => 'INBOX.Sent', 'drafts' => 'INBOX.Drafts', 'trash' => 'INBOX.Trash', 'spam' => 'INBOX.Junk', 'archive' => 'INBOX.Archive'] as $role => $path) {
            $this->folders[$role] = EmailFolder::create([
                'account_id' => $this->account->id, 'path' => $path, 'name' => $path, 'role' => $role,
                'sort_order' => EmailFolder::ROLE_ORDER[$role] ?? 100,
            ]);
        }
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->uploads);
        parent::tearDown();
    }

    /** @return SentMessage[] */
    protected function sentMessages(): array
    {
        if (! config('mail.mailers.mailbox')) {
            return []; // el mailer «mailbox» se crea en el primer envío
        }

        return app('mail.manager')->mailer('mailbox')->getSymfonyTransport()->messages()->all();
    }

    protected function lastEmail(): Email
    {
        $all = $this->sentMessages();
        $this->assertNotEmpty($all, 'No se envió ningún correo');

        return end($all)->getOriginalMessage();
    }

    /** Correo recibido en la Bandeja de entrada (con hilo). */
    protected function inbound(array $over = []): EmailMessage
    {
        $thread = EmailThread::create([
            'account_id' => $this->account->id, 'subject' => $over['subject'] ?? 'Cotizar caldera',
            'normalized_subject' => EmailThread::normalizeSubject($over['subject'] ?? 'Cotizar caldera'), 'status' => 'open',
        ]);
        $folder = $over['folder'] ?? $this->folders['inbox'];
        unset($over['folder']);
        $msg = new EmailMessage(array_merge([
            'account_id' => $this->account->id,
            'folder_id'  => $folder->id,
            'thread_id'  => $thread->id,
            'uid'        => random_int(10, 900),
            'from_email' => 'carlos@cliente.com',
            'from_name'  => 'Carlos Herrera',
            'to'         => [['email' => 'administracion@equiterm.test', 'name' => 'Administración']],
            'subject'    => 'Cotizar caldera',
            'html_body'  => '<html><head><title>x</title><script>alert(1)</script></head><body><p>Necesito una caldera de 50 HP</p></body></html>',
            'text_body'  => 'Necesito una caldera de 50 HP',
            'snippet'    => 'Necesito una caldera',
            'sent_at'    => now()->subHour(),
            'direction'  => 'in',
            'is_read'    => false,
        ], $over));
        $msg->setMessageIdValue($over['message_id'] ?? '<orig-' . uniqid() . '@cliente.com>');
        $msg->save();
        $folder->increment('total_count');
        if (! $msg->is_read) {
            $folder->increment('unread_count');
        }
        $thread->refreshAggregates();

        return $msg->fresh();
    }

    protected function attachmentFor(EmailMessage $msg, string $name = 'ficha.pdf', string $contents = '%PDF-1.4 ficha', array $over = []): EmailAttachment
    {
        $rel = EmailAttachment::DIR . '/test/' . $msg->id . '/' . $name;
        $full = $this->uploads . '/' . $rel;
        @mkdir(dirname($full), 0775, true);
        file_put_contents($full, $contents);

        return EmailAttachment::create(array_merge([
            'message_id' => $msg->id, 'filename' => $name, 'mime' => 'application/pdf',
            'size' => strlen($contents), 'path' => $rel,
        ], $over));
    }
}
