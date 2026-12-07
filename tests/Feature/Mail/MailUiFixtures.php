<?php

namespace Tests\Feature\Mail;

use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailFolder;
use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;

/** Buzón de prueba (sin IMAP) para las pruebas de las pantallas de Gestión de correos. */
trait MailUiFixtures
{
    protected User $admin;

    protected EmailAccount $account;

    /** @var array<string, EmailFolder> */
    protected array $folders = [];

    protected function seedMailbox(): void
    {
        $this->withoutVite();
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $this->admin = $this->makeUser($role);

        $this->account = EmailAccount::create([
            'name' => 'Ventas Equiterm', 'email' => 'ventas@equiterm.test', 'from_name' => 'Ventas Equiterm',
            'username' => 'ventas@equiterm.test', 'password' => 'secreto', 'last_synced_at' => now()->subMinutes(3),
        ]);
        $i = 0;
        foreach (['inbox' => 'INBOX', 'drafts' => 'INBOX.Drafts', 'sent' => 'INBOX.Sent', 'archive' => 'INBOX.Archive', 'spam' => 'INBOX.Junk', 'trash' => 'INBOX.Trash', 'custom' => 'INBOX.Clientes VIP'] as $role => $path) {
            $this->folders[$role] = EmailFolder::create([
                'account_id' => $this->account->id, 'path' => $path, 'name' => $role === 'custom' ? 'Clientes VIP' : $path,
                'role' => $role, 'delimiter' => '.', 'sort_order' => ++$i,
            ]);
        }
    }

    protected function makeUser(Role $role): User
    {
        return User::create([
            'first_name' => 'Usu', 'last_name' => 'Prueba', 'position' => 'Ventas',
            'phone' => '5555555555', 'email' => 'u-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active', 'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)), 'role_id' => $role->id,
        ]);
    }

    /** Usuario de un rol con solo las acciones indicadas del módulo 'emails'. */
    protected function userWithEmails(array $actions): User
    {
        Permission::syncFromConfig();
        $role = Role::create(['name_role' => 'Vendedor ' . uniqid(), 'name_role_es' => 'Vendedor']);
        $ids = Permission::query()->where('module', 'emails')->whereIn('action', $actions)->pluck('id');
        $role->permissions()->sync($ids);

        return $this->makeUser($role);
    }

    protected function thread(string $subject, array $messages, array $threadAttrs = []): EmailThread
    {
        $t = EmailThread::create(array_merge([
            'account_id' => $this->account->id, 'subject' => $subject, 'normalized_subject' => EmailThread::normalizeSubject($subject),
        ], $threadAttrs));
        foreach ($messages as $k => $m) {
            $folder = $this->folders[$m['folder'] ?? 'inbox'];
            unset($m['folder']);
            EmailMessage::create(array_merge([
                'account_id' => $this->account->id, 'folder_id' => $folder->id, 'thread_id' => $t->id, 'uid' => random_int(1, 10_000_000),
                'from_email' => 'cliente@acme.test', 'from_name' => 'Juan Cliente', 'to' => [['email' => 'ventas@equiterm.test', 'name' => 'Ventas']],
                'subject' => $subject, 'text_body' => 'Hola, ¿me pueden cotizar una caldera?', 'snippet' => 'Hola, ¿me pueden cotizar una caldera?',
                'sent_at' => now()->subMinutes(60 - $k), 'direction' => 'in', 'is_read' => false,
            ], $m));
        }
        $t->refreshAggregates();

        return $t->fresh();
    }
}
