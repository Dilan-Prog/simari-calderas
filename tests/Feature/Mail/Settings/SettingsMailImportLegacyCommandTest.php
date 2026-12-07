<?php

namespace Tests\Feature\Mail\Settings;

use App\Models\Mail\EmailAccount;
use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class SettingsMailImportLegacyCommandTest extends MailSettingsTestCase
{
    private function legacy(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::create(['key' => $key, 'value' => $value, 'type' => 'string', 'group_name' => 'integraciones']);
        }
    }

    public function test_crea_el_buzon_desde_mail_inbox_y_es_idempotente(): void
    {
        $this->legacy([
            'mail.inbox.from_address' => 'administracion@example.com',
            'mail.inbox.from_name'    => 'Equiterm',
            'mail.inbox.username'     => 'administracion@example.com',
            'mail.inbox.password'     => Crypt::encryptString('pw-legado'),
        ]);

        $this->artisan('mail:import-legacy-settings')
            ->expectsOutputToContain('Buzón administracion@example.com creado')
            ->assertSuccessful();

        $account = EmailAccount::firstOrFail();
        $this->assertSame('administracion@example.com', $account->email);
        $this->assertSame('administracion@example.com', $account->username);
        $this->assertSame('Equiterm', $account->from_name);
        $this->assertSame('pw-legado', $account->password);
        $this->assertSame('imap.hostinger.com', $account->imap_host);
        $this->assertSame(993, $account->imap_port);
        $this->assertSame('smtp.hostinger.com', $account->smtp_host);
        $this->assertSame(465, $account->smtp_port);
        $this->assertSame('n8n', $account->intake_mode);
        $this->assertNotSame('pw-legado', DB::table('email_accounts')->value('password'));

        $this->artisan('mail:import-legacy-settings')
            ->expectsOutputToContain('Ya existe un buzón')
            ->assertSuccessful();
        $this->assertSame(1, EmailAccount::count());
    }

    public function test_falla_sin_datos_del_buzon_de_leads(): void
    {
        $this->artisan('mail:import-legacy-settings')->assertFailed();
        $this->assertSame(0, EmailAccount::count());
    }

    public function test_contrasena_ilegible_cuenta_como_faltante(): void
    {
        $this->legacy(['mail.inbox.username' => 'a@example.com', 'mail.inbox.password' => 'no-cifrada']);

        $this->artisan('mail:import-legacy-settings')->assertFailed();
        $this->assertSame(0, EmailAccount::count());
    }
}
