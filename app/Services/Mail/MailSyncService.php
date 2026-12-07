<?php

namespace App\Services\Mail;

use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailFolder;
use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use App\Services\Mail\Imap\MailboxClient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sincroniza un buzón IMAP con la base local.
 *
 * Por carpeta (incremental por UID, sin marcar nada como leído):
 *  1. STATUS → uidvalidity, total y no leídos. Si cambió uidvalidity, los UIDs
 *     locales se olvidan (uid = null) y se vuelven a ligar por Message-ID.
 *  2. Flags de los últimos FLAG_WINDOW UIDs locales (\Seen \Flagged \Answered
 *     \Draft \Deleted); los que ya no existen en el servidor → is_deleted.
 *  3. UIDs del servidor (todas, o desde import_days) menos los ya importados =
 *     faltantes. Se importan primero los más recientes, hasta $max por corrida;
 *     la importación inicial de un buzón grande se completa en varias corridas
 *     del cron (cada minuto) sin repetir trabajo.
 *  4. Con la lista completa, los UIDs locales que ya no están → is_deleted.
 *
 * Un correo dañado nunca detiene la sincronización: el error se acumula y tras
 * MAX_FAILURES intentos ese UID se omite (salvo con --full).
 */
class MailSyncService
{
    public const FLAG_WINDOW = 300;

    public const MAX_FAILURES = 3;

    /** Tiempo máximo por corrida (s): menor que el candado withoutOverlapping(10 min). */
    public const TIME_BUDGET = 480;

    private ?MailboxClient $mailbox = null;

    private bool $full = false;

    private ?float $deadline = null;

    public function __construct(
        private ImapConnector $connector,
        private FolderRoleDetector $roles,
        private MessageImporter $importer,
    ) {
    }

    /** --full: ignora last_uid / import_days / UIDs fallidos (igual deduplica). */
    public function setFull(bool $full = true): static
    {
        $this->full = $full;

        return $this;
    }

    /**
     * @return array{folders:int, imported:int, updated:int, errors:string[], remaining:int}
     */
    public function syncAccount(EmailAccount $account, int $maxPerFolder = 200): array
    {
        $result = ['folders' => 0, 'imported' => 0, 'updated' => 0, 'errors' => [], 'remaining' => 0];
        $this->deadline = microtime(true) + self::TIME_BUDGET;
        $own = $this->mailbox === null;

        try {
            $this->mailbox ??= $this->connector->mailbox($account);
            $folders = $this->syncFolders($account);
            $result['folders'] = $folders->count();

            // Primero se reintentan las operaciones IMAP pendientes del agente de acciones
            // (STORE/MOVE/APPEND que fallaron): así la sincronización no las "deshace" ni duplica copias.
            $this->retryPending($account);

            foreach ($folders->where('is_selectable', true) as $folder) {
                try {
                    $r = $this->syncFolder($folder, $maxPerFolder);
                    $result['imported'] += $r['imported'];
                    $result['updated'] += $r['updated'];
                    $result['remaining'] += $r['remaining'];
                    foreach ($r['errors'] as $e) {
                        $result['errors'][] = $folder->name . ': ' . $e;
                    }
                } catch (Throwable $e) {
                    $result['errors'][] = $folder->name . ': ' . ImapConnector::friendlyError($e);
                    Log::warning('Correo: error al sincronizar carpeta', ['folder' => $folder->path, 'error' => $e->getMessage()]);
                }
            }

            $account->forceFill([
                'last_synced_at' => now(),
                'last_error'     => $result['errors'] ? mb_substr(implode("\n", array_slice($result['errors'], 0, 10)), 0, 5000) : null,
            ])->save();
        } catch (Throwable $e) {
            $msg = ImapConnector::friendlyError($e);
            $result['errors'][] = $msg;
            $account->forceFill(['last_error' => $msg])->save();
            Log::warning('Correo: error al sincronizar buzón', ['account' => $account->id, 'error' => $e->getMessage()]);
        } finally {
            if ($own && $this->mailbox) {
                $this->mailbox->disconnect();
                $this->mailbox = null;
            }
            $this->deadline = null;
        }

        return $result;
    }

    /**
     * Crea/actualiza las carpetas locales según el servidor.
     *
     * @return Collection<int, EmailFolder>
     */
    public function syncFolders(EmailAccount $account): Collection
    {
        $mailbox = $this->mailbox ?? $this->connector->mailbox($account);
        $remote = $mailbox->folders();

        // Rol por carpeta; si dos reclaman el mismo rol especial gana la que trae atributo SPECIAL-USE.
        $items = [];
        foreach ($remote as $f) {
            $role = $this->roles->detect($f['name'], $f['attributes']);
            $special = (bool) array_intersect(array_map('strtolower', $f['attributes']), ['\\sent', '\\drafts', '\\trash', '\\junk', '\\archive']);
            $items[] = $f + ['role' => $role, 'special' => $special];
        }
        $byRole = [];
        foreach ($items as $i => $it) {
            if ($it['role'] === 'custom' || ! $it['selectable']) {
                continue;
            }
            $cur = $byRole[$it['role']] ?? null;
            if ($cur === null || ($it['special'] && ! $items[$cur]['special'])) {
                $byRole[$it['role']] = $i;
            }
        }
        foreach ($items as $i => $it) {
            if ($it['role'] !== 'custom' && ($byRole[$it['role']] ?? null) !== $i) {
                $items[$i]['role'] = 'custom';
            }
        }

        $seen = [];
        foreach ($items as $it) {
            $folder = EmailFolder::firstOrNew(['account_id' => $account->id, 'path' => $it['path']]);
            $folder->fill([
                'name'          => mb_substr(FolderRoleDetector::displayName($it['name'], $it['delimiter']), 0, 190),
                'role'          => $it['role'],
                'delimiter'     => $it['delimiter'],
                'is_selectable' => $it['selectable'],
                'is_subscribed' => true,
                'sort_order'    => EmailFolder::ROLE_ORDER[$it['role']] ?? 100,
            ]);
            $folder->save();
            $seen[] = $folder->id;
        }

        // Carpetas que ya no existen en el servidor: sus correos quedan como borrados
        // (si la carpeta se renombró, se vuelven a ligar por Message-ID al importarla).
        if ($remote) {
            $gone = EmailFolder::where('account_id', $account->id)->whereNotIn('id', $seen)->get();
            foreach ($gone as $g) {
                $threadIds = EmailMessage::where('folder_id', $g->id)->whereNotNull('thread_id')->distinct()->pluck('thread_id');
                EmailMessage::where('folder_id', $g->id)->update(['is_deleted' => true, 'uid' => null]);
                $g->delete();
                $this->refreshThreads($threadIds->all());
            }
        }

        if ($this->mailbox === null) {
            $mailbox->disconnect();
        }

        return EmailFolder::where('account_id', $account->id)->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * @return array{imported:int, updated:int, errors:string[], remaining:int}
     */
    public function syncFolder(EmailFolder $folder, int $max): array
    {
        $result = ['imported' => 0, 'updated' => 0, 'errors' => [], 'remaining' => 0];
        $account = $folder->account;
        $own = $this->mailbox === null;
        $mailbox = $this->mailbox ?? $this->connector->mailbox($account);

        try {
            $status = $mailbox->status($folder->path);

            // 1) UIDVALIDITY distinto: los UIDs locales ya no sirven.
            if ($folder->uidvalidity && $status['uidvalidity'] && (int) $folder->uidvalidity !== (int) $status['uidvalidity']) {
                EmailMessage::where('folder_id', $folder->id)->update(['uid' => null]);
                $folder->last_uid = 0;
                Cache::forget($this->failKey($folder));
            }
            $folder->uidvalidity = $status['uidvalidity'] ?: $folder->uidvalidity;

            // 2) Flags de los más recientes + borrados.
            $result['updated'] += $this->refreshFlags($mailbox, $folder);

            // 3) Faltantes.
            $since = (! $this->full && $account->import_days) ? now()->subDays($account->import_days)->startOfDay() : null;
            $uidNext = $status['uidnext'] ?? null;
            $aliveLocal = EmailMessage::where('folder_id', $folder->id)->whereNotNull('uid')->where('is_deleted', false)->count();
            $upToDate = ! $this->full && ! $since && $uidNext && (int) $folder->last_uid >= $uidNext - 1 && $aliveLocal === (int) $status['messages'];

            if (! $upToDate) {
                $serverUids = $mailbox->searchUids($folder->path, $since);
                $local = EmailMessage::where('folder_id', $folder->id)->whereNotNull('uid')->pluck('uid')->map(fn ($u) => (int) $u)->all();
                $localSet = array_flip($local);
                $failed = $this->full ? [] : (array) Cache::get($this->failKey($folder), []);

                $missing = [];
                foreach ($serverUids as $u) {
                    if (! isset($localSet[$u]) && (($failed[$u] ?? 0) < self::MAX_FAILURES)) {
                        $missing[] = $u;
                    }
                }
                rsort($missing); // más recientes primero
                $batch = array_slice($missing, 0, max(0, $max));

                $r = $this->importBatch($mailbox, $folder, $batch);
                $result['imported'] += $r['imported'];
                $result['updated'] += $r['updated'];
                $result['errors'] = array_merge($result['errors'], $r['errors']);
                $result['remaining'] = max(0, count($missing) - $r['processed']);

                $maxServer = $serverUids ? max($serverUids) : 0;
                if ($result['remaining'] === 0) {
                    $folder->last_uid = max((int) $folder->last_uid, $maxServer, $uidNext ? $uidNext - 1 : 0);
                } elseif ($r['done']) {
                    $folder->last_uid = max((int) $folder->last_uid, max($r['done']));
                }

                // 4) Con la lista completa: lo que ya no está en el servidor quedó borrado.
                if ($since === null) {
                    $serverSet = array_flip($serverUids);
                    $gone = array_values(array_filter($local, fn ($u) => ! isset($serverSet[$u])));
                    $this->markVanished($folder, $gone);

                    if ($result['remaining'] === 0) {
                        // Filas que no se pudieron volver a ligar tras un cambio de UIDVALIDITY.
                        $ids = EmailMessage::where('folder_id', $folder->id)->whereNull('uid')->whereNull('send_status')
                            ->where('is_deleted', false)->pluck('id')->all();
                        $this->markVanishedIds($ids);
                    }
                }
            }

            $folder->total_count = (int) $status['messages'];
            $folder->unread_count = $status['unseen'] !== null
                ? (int) $status['unseen']
                : EmailMessage::where('folder_id', $folder->id)->where('is_deleted', false)->where('is_read', false)->count();
            $folder->synced_at = now();
            $folder->save();
        } finally {
            if ($own) {
                $mailbox->disconnect();
            }
        }

        return $result;
    }

    /**
     * Descarga e importa los UIDs dados (en bloques), sin detenerse por errores.
     *
     * @return array{imported:int, updated:int, errors:string[], processed:int, done:int[]}
     */
    private function importBatch(MailboxClient $mailbox, EmailFolder $folder, array $uids): array
    {
        $out = ['imported' => 0, 'updated' => 0, 'errors' => [], 'processed' => 0, 'done' => []];
        $account = $folder->account;
        $pushRead = [];
        $pushStar = [];
        $failed = (array) Cache::get($this->failKey($folder), []);
        $failedChanged = false;

        foreach (array_chunk($uids, 25) as $chunk) {
            if ($this->deadline && microtime(true) > $this->deadline) {
                break;
            }
            try {
                $fetched = $mailbox->fetchMessages($folder->path, $chunk);
            } catch (Throwable $e) {
                $out['errors'][] = 'No se pudieron descargar ' . count($chunk) . ' correos: ' . ImapConnector::friendlyError($e);
                $out['processed'] += count($chunk);
                continue;
            }

            foreach ($chunk as $uid) {
                $out['processed']++;
                if (! isset($fetched[$uid])) {
                    continue; // borrado entre SEARCH y FETCH
                }
                try {
                    $msg = $this->importer->importRaw($account, $folder, $fetched[$uid]['raw'], $uid, $fetched[$uid]['flags']);
                    $out['done'][] = $uid;
                    if ($this->importer->lastAction === 'created') {
                        $out['imported']++;
                        if (! empty($this->importer->lastRules['mark_read']) && ! in_array('\\seen', MessageImporter::normalizeFlags($fetched[$uid]['flags']), true)) {
                            $pushRead[] = $msg;
                        }
                        if (! empty($this->importer->lastRules['star'])) {
                            $pushStar[] = $msg;
                        }
                    } else {
                        $out['updated']++;
                    }
                    unset($failed[$uid]);
                } catch (Throwable $e) {
                    $failed[$uid] = ($failed[$uid] ?? 0) + 1;
                    $failedChanged = true;
                    $out['errors'][] = 'UID ' . $uid . ': ' . mb_substr($e->getMessage(), 0, 300);
                    Log::warning('Correo: no se pudo importar', ['folder' => $folder->path, 'uid' => $uid, 'error' => $e->getMessage()]);
                }
            }
            unset($fetched);
        }

        if ($failedChanged) {
            Cache::put($this->failKey($folder), $failed, now()->addDays(30));
        }

        $this->pushRuleFlags($pushRead, $pushStar);

        return $out;
    }

    /**
     * Refresca flags de los últimos FLAG_WINDOW UIDs locales y marca borrados los que faltan.
     *
     * @return int filas cambiadas
     */
    private function refreshFlags(MailboxClient $mailbox, EmailFolder $folder): int
    {
        $from = EmailMessage::where('folder_id', $folder->id)->whereNotNull('uid')->where('is_deleted', false)
            ->orderByDesc('uid')->skip(self::FLAG_WINDOW - 1)->value('uid');
        $from = $from ? (int) $from : (int) EmailMessage::where('folder_id', $folder->id)->whereNotNull('uid')->where('is_deleted', false)->min('uid');
        if (! $from) {
            return 0;
        }

        $remote = $mailbox->fetchFlagsFrom($folder->path, $from);
        // Incluye las marcadas \Deleted (pueden recuperarse en el servidor).
        $rows = EmailMessage::where('folder_id', $folder->id)->where('uid', '>=', $from)
            ->get(['id', 'uid', 'thread_id', 'direction', 'is_read', 'is_starred', 'is_answered', 'is_draft', 'is_deleted']);

        $changed = 0;
        $threads = [];
        $gone = [];
        foreach ($rows as $m) {
            if (! isset($remote[$m->uid])) {
                if (! $m->is_deleted) {
                    $gone[] = $m->uid;
                }
                continue;
            }
            $flags = $remote[$m->uid];
            $this->importer->applyFlags($m, $flags, $folder->role);
            $m->is_deleted = in_array('\\deleted', MessageImporter::normalizeFlags($flags), true);
            if ($m->isDirty()) {
                $m->save();
                $changed++;
                $threads[] = $m->thread_id;
            }
        }
        $this->refreshThreads($threads);
        $changed += $this->markVanished($folder, $gone);

        return $changed;
    }

    /** Marca is_deleted las filas de esos UIDs (ya no existen en el servidor). */
    private function markVanished(EmailFolder $folder, array $uids): int
    {
        if (! $uids) {
            return 0;
        }
        $ids = [];
        foreach (array_chunk($uids, 1000) as $chunk) {
            $ids = array_merge($ids, EmailMessage::where('folder_id', $folder->id)->whereIn('uid', $chunk)->where('is_deleted', false)->pluck('id')->all());
        }

        return $this->markVanishedIds($ids);
    }

    /**
     * is_deleted = true. Si existe otra copia viva del mismo Message-ID en la cuenta
     * (p. ej. se movió a una carpeta que se sincronizó antes), la fila desaparecida
     * se elimina para no duplicar adjuntos ni el hilo.
     */
    private function markVanishedIds(array $ids): int
    {
        if (! $ids) {
            return 0;
        }
        $threads = [];
        $count = 0;
        foreach (array_chunk($ids, 500) as $chunk) {
            $rows = EmailMessage::whereIn('id', $chunk)->get(['id', 'account_id', 'message_id_hash', 'thread_id', 'send_status']);
            foreach ($rows as $m) {
                $threads[] = $m->thread_id;
                $sibling = $m->message_id_hash && $m->send_status === null
                    ? EmailMessage::where('account_id', $m->account_id)->where('message_id_hash', $m->message_id_hash)
                        ->where('id', '!=', $m->id)->where('is_deleted', false)->whereNotNull('folder_id')->exists()
                    : false;
                if ($sibling) {
                    $store = app(AttachmentStore::class);
                    foreach ($m->attachments()->get() as $att) {
                        $store->delete($att);
                    }
                    $m->delete();
                } else {
                    EmailMessage::whereKey($m->id)->update(['is_deleted' => true]);
                }
                $count++;
            }
        }
        $this->refreshThreads($threads);

        return $count;
    }

    private function refreshThreads(array $ids): void
    {
        foreach (array_unique(array_filter($ids)) as $id) {
            EmailThread::find($id)?->refreshAggregates();
        }
    }

    /** Reintenta operaciones/copias pendientes de ImapActions (si existe). */
    private function retryPending(EmailAccount $account): void
    {
        if (! class_exists(ImapActions::class)) {
            return;
        }
        try {
            $actions = app(ImapActions::class);
            $actions->retryPendingOps($account);
            $actions->retryPendingAppends($account);
        } catch (Throwable $e) {
            Log::info('Correo: no se pudieron reintentar operaciones pendientes', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Refleja en IMAP lo que pidieron las reglas (marcar leído / destacar) con el
     * gateway de escritura de ImapActions. El cambio local ya se hizo al importar.
     *
     * @param EmailMessage[] $read
     * @param EmailMessage[] $star
     */
    private function pushRuleFlags(array $read, array $star): void
    {
        if ((! $read && ! $star) || ! class_exists(ImapActions::class)) {
            return;
        }
        try {
            $gateway = ImapActions::gateway();
            foreach ([['\\Seen', $read], ['\\Flagged', $star]] as [$flag, $msgs]) {
                $byPath = [];
                foreach ($msgs as $m) {
                    if ($m->uid && $m->folder) {
                        $byPath[$m->folder->path][] = (int) $m->uid;
                    }
                }
                foreach ($byPath as $path => $uids) {
                    $gateway->setFlags($msgs[0]->account, $path, $uids, [$flag], true);
                }
            }
        } catch (Throwable $e) {
            Log::info('Correo: no se pudieron reflejar flags de reglas en IMAP', ['error' => $e->getMessage()]);
        }
    }

    private function failKey(EmailFolder $folder): string
    {
        return 'mail-sync:failed:' . $folder->id . ':' . ($folder->uidvalidity ?? 0);
    }
}
