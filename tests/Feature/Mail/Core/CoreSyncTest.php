<?php

namespace Tests\Feature\Mail\Core;

use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailFolder;
use App\Models\Mail\EmailMessage;
use App\Services\Mail\FolderRoleDetector;
use App\Services\Mail\Imap\MailboxClient;
use App\Services\Mail\ImapConnector;
use App\Services\Mail\MailSyncService;

class CoreSyncTest extends CoreTestCase
{
    private FakeMailbox $box;

    protected function setUp(): void
    {
        parent::setUp();
        $this->box = new FakeMailbox();
        $box = $this->box;
        $this->app->instance(ImapConnector::class, new class(new FolderRoleDetector(), $box) extends ImapConnector {
            public function __construct(FolderRoleDetector $r, private FakeMailbox $box)
            {
                parent::__construct($r);
            }

            public function mailbox(EmailAccount $account): MailboxClient
            {
                return $this->box;
            }
        });

        $this->box->addFolder('INBOX');
        $this->box->addFolder('INBOX.Sent', ['\\HasNoChildren', '\\Sent']);
        $this->box->addFolder('INBOX.Drafts');
        $this->box->addFolder('INBOX.Trash');
        $this->box->addFolder('INBOX.Clientes');
    }

    private function sync(EmailAccount $a, int $max = 200): array
    {
        return app(MailSyncService::class)->syncAccount($a, $max);
    }

    /** Correo sintético con Message-ID propio. */
    private function mail(int $n, string $from = 'cliente@empresa.test'): string
    {
        return "Message-ID: <m{$n}@empresa.test>\r\nDate: " . now()->subDays(100 - $n)->toRfc2822String() . "\r\nFrom: {$from}\r\n"
            . "To: administracion@equiterm.test\r\nSubject: Asunto número {$n}\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nCuerpo {$n}\r\n";
    }

    public function test_sincroniza_carpetas_con_roles_y_orden(): void
    {
        $a = $this->account();
        $r = $this->sync($a);

        $this->assertSame(5, $r['folders']);
        $folders = EmailFolder::where('account_id', $a->id)->orderBy('sort_order')->get();
        $this->assertSame(['inbox', 'drafts', 'sent', 'trash', 'custom'], $folders->pluck('role')->all());
        $this->assertSame('Clientes', $folders->last()->name);
        $this->assertSame('Enviados', $folders->firstWhere('role', 'sent')->displayName());
        $this->assertNotNull($a->fresh()->last_synced_at);
        $this->assertNull($a->fresh()->last_error);
    }

    public function test_importacion_inicial_por_tandas_mas_recientes_primero_sin_marcar_leido(): void
    {
        $a = $this->account();
        for ($i = 1; $i <= 7; $i++) {
            $this->box->add('INBOX', $i * 10, $this->mail($i), $i === 3 ? ['\\Seen'] : []);
        }
        $this->box->add('INBOX.Sent', 5, $this->fixture('sent.eml'), ['\\Seen']);

        $r1 = $this->sync($a, 3);
        $this->assertSame(4, $r1['imported']); // 3 de INBOX + 1 de Enviados
        $this->assertSame(4, $r1['remaining']);
        $inbox = EmailFolder::where('path', 'INBOX')->first();
        $this->assertSame([70, 60, 50], EmailMessage::where('folder_id', $inbox->id)->orderByDesc('uid')->pluck('uid')->all());

        $this->sync($a, 3);
        $r3 = $this->sync($a, 3);
        $this->assertSame(0, $r3['remaining']);
        $this->assertSame(7, EmailMessage::where('folder_id', $inbox->id)->count());

        // Nada se marcó como leído en el servidor ni localmente.
        $this->assertSame(['\\Seen'], $this->box->folders['INBOX']['messages'][30]['flags']);
        $this->assertSame([], $this->box->folders['INBOX']['messages'][10]['flags']);
        $this->assertTrue(EmailMessage::where('uid', 30)->first()->is_read);
        $this->assertFalse(EmailMessage::where('uid', 10)->first()->is_read);

        $inbox->refresh();
        $this->assertSame(7, $inbox->total_count);
        $this->assertSame(6, $inbox->unread_count);
        $this->assertSame(70, $inbox->last_uid);
        $this->assertSame(1, $inbox->uidvalidity);

        // Corrida siguiente sin cambios: no descarga nada.
        $calls = $this->box->fetchCalls;
        $r4 = $this->sync($a, 3);
        $this->assertSame(0, $r4['imported']);
        $this->assertSame($calls, $this->box->fetchCalls);
    }

    public function test_refresca_flags_y_detecta_borrados_y_movidos(): void
    {
        $a = $this->account();
        $this->box->add('INBOX', 1, $this->mail(1));
        $this->box->add('INBOX', 2, $this->mail(2));
        $this->box->add('INBOX', 3, $this->mail(3));
        $this->sync($a);

        // En Outlook: lee el 1, destaca el 2 y mueve el 3 a "Clientes".
        $this->box->folders['INBOX']['messages'][1]['flags'] = ['\\Seen'];
        $this->box->folders['INBOX']['messages'][2]['flags'] = ['\\Flagged'];
        $raw3 = $this->box->folders['INBOX']['messages'][3]['raw'];
        unset($this->box->folders['INBOX']['messages'][3]);
        $this->box->add('INBOX.Clientes', 9, $raw3);
        $id3 = EmailMessage::where('uid', 3)->value('id');

        $r = $this->sync($a);

        $this->assertSame([], $r['errors']);
        $this->assertTrue(EmailMessage::where('message_id', 'm1@empresa.test')->first()->is_read);
        $this->assertTrue(EmailMessage::where('message_id', 'm2@empresa.test')->first()->is_starred);
        $moved = EmailMessage::find($id3);
        $this->assertSame('INBOX.Clientes', $moved->folder->path);
        $this->assertSame(9, $moved->uid);
        $this->assertFalse($moved->is_deleted);
        $this->assertSame(3, EmailMessage::count());

        // Borrado definitivo en el servidor.
        unset($this->box->folders['INBOX']['messages'][2]);
        $this->sync($a);
        $this->assertTrue(EmailMessage::where('message_id', 'm2@empresa.test')->first()->is_deleted);
    }

    public function test_movido_a_carpeta_que_se_sincroniza_antes_no_deja_duplicado(): void
    {
        $a = $this->account();
        $this->box->add('INBOX.Clientes', 4, $this->mail(4));
        $this->sync($a);
        // Se mueve de "Clientes" (orden 100) a INBOX (orden 10): INBOX se sincroniza primero.
        $raw = $this->box->folders['INBOX.Clientes']['messages'][4]['raw'];
        unset($this->box->folders['INBOX.Clientes']['messages'][4]);
        $this->box->add('INBOX', 50, $raw);

        $this->sync($a);

        $rows = EmailMessage::where('message_id', 'm4@empresa.test')->get();
        $this->assertCount(1, $rows);
        $this->assertSame('INBOX', $rows[0]->folder->path);
    }

    public function test_cambio_de_uidvalidity_religa_sin_duplicar(): void
    {
        $a = $this->account();
        $this->box->add('INBOX', 1, $this->mail(1));
        $this->box->add('INBOX', 2, $this->mail(2));
        $this->sync($a);
        $ids = EmailMessage::orderBy('id')->pluck('id')->all();

        $msgs = $this->box->folders['INBOX']['messages'];
        $this->box->folders['INBOX'] = ['attributes' => [], 'uidvalidity' => 99, 'messages' => [101 => $msgs[1], 102 => $msgs[2]]];
        $this->sync($a);

        $this->assertSame($ids, EmailMessage::orderBy('id')->pluck('id')->all());
        $this->assertSame(101, EmailMessage::where('message_id', 'm1@empresa.test')->value('uid'));
        $this->assertSame(102, EmailMessage::where('message_id', 'm2@empresa.test')->value('uid'));
        $this->assertSame(99, EmailFolder::where('path', 'INBOX')->value('uidvalidity'));
    }

    public function test_un_correo_danado_no_detiene_la_sincronizacion(): void
    {
        $a = $this->account();
        $this->box->add('INBOX', 1, $this->mail(1));
        $this->box->add('INBOX', 2, $this->mail(2));
        $importer = new class(...array_map('app', [\App\Services\Mail\AttachmentStore::class, \App\Services\Mail\ThreadResolver::class, \App\Services\Mail\BounceDetector::class, \App\Services\Mail\ContactMatcher::class, \App\Services\Mail\MailRuleEngine::class, \App\Services\Mail\LeadIntakeBridge::class])) extends \App\Services\Mail\MessageImporter {
            public function importRaw(EmailAccount $account, ?EmailFolder $folder, string $rawMime, ?int $uid = null, array $flags = []): EmailMessage
            {
                if ($uid === 2) {
                    throw new \RuntimeException('MIME roto');
                }

                return parent::importRaw($account, $folder, $rawMime, $uid, $flags);
            }
        };
        $this->app->instance(\App\Services\Mail\MessageImporter::class, $importer);

        $r = $this->sync($a);

        $this->assertSame(1, $r['imported']);
        $this->assertStringContainsString('UID 2: MIME roto', implode("\n", $r['errors']));
        $this->assertStringContainsString('MIME roto', $a->fresh()->last_error);
        $this->assertSame(1, EmailMessage::count());
    }

    public function test_comando_mail_sync_solo_cuentas_activas(): void
    {
        $a = $this->account();
        $this->account(['email' => 'pausada@equiterm.test', 'username' => 'p', 'sync_enabled' => false]);
        $this->box->add('INBOX', 1, $this->mail(1));

        $this->artisan('mail:sync', ['--max' => 50])
            ->expectsOutputToContain('administracion@equiterm.test: 5 carpetas, 1 nuevos')
            ->doesntExpectOutputToContain('pausada@')
            ->assertSuccessful();

        $this->assertSame(1, EmailMessage::where('account_id', $a->id)->count());
    }

    public function test_regla_marcar_leido_se_refleja_en_imap(): void
    {
        $gateway = new \Tests\Feature\Mail\Send\FakeImapGateway();
        $this->app->instance(\App\Services\Mail\Contracts\ImapGateway::class, $gateway);
        \App\Models\Mail\EmailRule::create(['name' => 'Leer', 'conditions' => [['field' => 'from', 'op' => 'contains', 'value' => 'boletin']],
            'actions' => [['type' => 'mark_read']]]);
        $a = $this->account();
        $this->box->add('INBOX', 7, $this->mail(7, 'boletin@noticias.test'));

        $this->sync($a);

        $this->assertTrue(EmailMessage::where('uid', 7)->first()->is_read);
        $this->assertNotEmpty(array_filter($gateway->calls, fn ($c) => str_contains(json_encode($c), 'Seen')));
    }
}
