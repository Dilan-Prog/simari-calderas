<?php

namespace Tests\Feature\Mail\Core;

use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailMessage;
use App\Services\Mail\ContactMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Una dirección que rebotó (p. ej. "facturacio@" sin la n) no se vuelve a sugerir. */
class CoreContactMatcherBounceTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_sugiere_direcciones_que_rebotaron(): void
    {
        $acc = EmailAccount::create(['name' => 'A', 'email' => 'administracion@equiterm.test', 'username' => 'a', 'password' => 'x']);
        EmailMessage::create(['account_id' => $acc->id, 'direction' => 'out', 'to' => [['email' => 'facturacio@equiterm.test', 'name' => null]], 'subject' => 'x', 'sent_at' => now()]);
        EmailMessage::create(['account_id' => $acc->id, 'direction' => 'out', 'to' => [['email' => 'facturacion@equiterm.test', 'name' => null]], 'subject' => 'y', 'sent_at' => now()]);
        EmailMessage::create(['account_id' => $acc->id, 'direction' => 'in', 'from_email' => 'mailer-daemon@hostinger.com', 'is_bounce' => true, 'bounce_recipient' => 'facturacio@equiterm.test', 'subject' => 'Undeliverable', 'sent_at' => now()]);

        $emails = array_column(app(ContactMatcher::class)->search('factura'), 'email');

        $this->assertContains('facturacion@equiterm.test', $emails);
        $this->assertNotContains('facturacio@equiterm.test', $emails);
    }
}
