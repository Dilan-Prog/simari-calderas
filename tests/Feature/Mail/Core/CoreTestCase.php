<?php

namespace Tests\Feature\Mail\Core;

use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailFolder;
use App\Models\Mail\EmailMessage;
use App\Services\Mail\MessageImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Base de pruebas del núcleo de correo: cuenta, carpetas, fixtures .eml y subidas en carpeta temporal. */
abstract class CoreTestCase extends TestCase
{
    use RefreshDatabase;

    protected string $uploads;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uploads = sys_get_temp_dir() . '/mail-core-tests-' . uniqid();
        File::ensureDirectoryExists($this->uploads);
        config(['uploads.base_path' => $this->uploads]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->uploads);
        parent::tearDown();
    }

    protected function account(array $over = []): EmailAccount
    {
        return EmailAccount::create($over + [
            'name' => 'Administración', 'email' => 'administracion@equiterm.test', 'username' => 'administracion@equiterm.test',
            'password' => 'secreto', 'intake_mode' => 'n8n',
        ]);
    }

    protected function folder(EmailAccount $account, string $role = 'inbox', ?string $path = null): EmailFolder
    {
        $path ??= match ($role) {
            'inbox' => 'INBOX', 'sent' => 'INBOX.Sent', 'drafts' => 'INBOX.Drafts', 'trash' => 'INBOX.Trash',
            'spam' => 'INBOX.Junk', 'archive' => 'INBOX.Archive', default => 'INBOX.' . ucfirst($role),
        };

        return EmailFolder::create(['account_id' => $account->id, 'path' => $path, 'name' => $path, 'role' => $role, 'sort_order' => EmailFolder::ROLE_ORDER[$role] ?? 100]);
    }

    protected function fixture(string $name): string
    {
        return file_get_contents(base_path('tests/fixtures/mail/' . $name));
    }

    /** Fixture con la fecha cambiada a "ahora" (para pruebas de recepción de leads). */
    protected function recent(string $name): string
    {
        return preg_replace('/^Date: .*$/m', 'Date: ' . now()->toRfc2822String(), $this->fixture($name), 1);
    }

    protected function import(EmailAccount $a, ?EmailFolder $f, string $raw, ?int $uid = null, array $flags = []): EmailMessage
    {
        return app(MessageImporter::class)->importRaw($a, $f, $raw, $uid, $flags);
    }
}
