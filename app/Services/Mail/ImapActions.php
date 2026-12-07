<?php

namespace App\Services\Mail;

use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailAttachment;
use App\Models\Mail\EmailFolder;
use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use App\Services\Mail\Contracts\ImapGateway;
use App\Support\UploadPath;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Acciones del usuario sobre correos (un mensaje o una conversación completa):
 * leído / no leído, destacar, mover, papelera, restaurar, borrar definitivo y vaciar carpeta.
 *
 * Siempre se aplica PRIMERO en la base de datos (la pantalla responde al instante) y
 * DESPUÉS en el buzón IMAP. Si el servidor falla, el cambio local se conserva, se registra
 * en el log y la operación queda pendiente: `retryPendingOps()` / `retryPendingAppends()`
 * la reintentan (las llama el comando mail:sync antes de sincronizar).
 */
class ImapActions
{
    /** Nota en send_error cuando el correo salió pero su copia no se pudo subir al buzón. */
    public const PENDING_APPEND_NOTE = 'Copia en el buzón pendiente (se reintenta al sincronizar).';

    public const PENDING_DIR = EmailAttachment::DIR . '/pending';

    private const MAX_PENDING_OPS = 500;

    private ImapGateway $imap;

    public function __construct(?ImapGateway $imap = null)
    {
        $this->imap = $imap ?? self::gateway();
    }

    /** Gateway registrado en el contenedor (pruebas) o el real sobre webklex. */
    public static function gateway(): ImapGateway
    {
        return app()->bound(ImapGateway::class) ? app(ImapGateway::class) : app(WebklexImapGateway::class);
    }

    // ── Flags ───────────────────────────────────────────────────────────

    /** Marca como leído / no leído. Devuelve cuántos mensajes cambiaron. */
    public function markRead(EmailMessage|EmailThread $target, bool $read = true): int
    {
        $msgs = $this->messagesOf($target)->filter(fn (EmailMessage $m) => $m->is_read !== $read);
        if ($msgs->isEmpty()) {
            return 0;
        }

        EmailMessage::whereIn('id', $msgs->pluck('id'))->update(['is_read' => $read]);
        foreach ($msgs->groupBy('folder_id') as $folderId => $group) {
            $this->adjustFolder($folderId ?: null, 0, $read ? -$group->count() : $group->count());
        }
        $this->refreshThreads($msgs->pluck('thread_id'));

        $this->imapFlags($msgs, ['\\Seen'], $read);

        return $msgs->count();
    }

    /**
     * Destacar. En una conversación: al destacar se marca el último mensaje (como Gmail);
     * al quitar, se quitan todos.
     */
    public function star(EmailMessage|EmailThread $target, bool $starred = true): int
    {
        $all = $this->messagesOf($target);
        if ($target instanceof EmailThread && $starred) {
            $last = $all->where('is_draft', false)->sortBy(fn ($m) => [$m->sent_at?->timestamp ?? 0, $m->id])->last() ?? $all->last();
            $msgs = collect($last && ! $last->is_starred ? [$last] : []);
        } else {
            $msgs = $all->filter(fn (EmailMessage $m) => $m->is_starred !== $starred);
        }

        if ($msgs->isNotEmpty()) {
            EmailMessage::whereIn('id', $msgs->pluck('id'))->update(['is_starred' => $starred]);
            $this->imapFlags($msgs, ['\\Flagged'], $starred);
        }
        $this->refreshThreads($all->pluck('thread_id'));

        return $msgs->count();
    }

    /** \Answered tras responder (lo usa MailSender). */
    public function markAnswered(EmailMessage $message): void
    {
        if (! $message->is_answered) {
            $message->forceFill(['is_answered' => true])->save();
        }
        $this->imapFlags(collect([$message]), ['\\Answered'], true);
    }

    // ── Mover / papelera ────────────────────────────────────────────────

    /** Mueve a otra carpeta del mismo buzón. Devuelve cuántos mensajes se movieron. */
    public function move(EmailMessage|EmailThread $target, EmailFolder $destination): int
    {
        $msgs = $this->messagesOf($target)->filter(fn (EmailMessage $m) => (int) $m->account_id === (int) $destination->account_id && (int) $m->folder_id !== (int) $destination->id);
        if ($msgs->isEmpty()) {
            return 0;
        }
        $account = $destination->account;

        // Origen (ruta + UID) antes de tocar la BD.
        $folders = EmailFolder::whereIn('id', $msgs->pluck('folder_id')->filter()->unique())->get()->keyBy('id');
        $origins = [];
        foreach ($msgs as $m) {
            $origins[$m->id] = ['path' => $folders[$m->folder_id]->path ?? null, 'uid' => $m->uid, 'folder_id' => $m->folder_id];
        }

        // BD: carpeta nueva, UID desconocido hasta que el servidor lo informe.
        EmailMessage::whereIn('id', $msgs->pluck('id'))->update(['folder_id' => $destination->id, 'uid' => null]);
        foreach ($msgs->groupBy('folder_id') as $folderId => $group) {
            $this->adjustFolder($folderId ?: null, -$group->count(), -$group->where('is_read', false)->count());
        }
        $this->adjustFolder($destination->id, $msgs->count(), $msgs->where('is_read', false)->count());
        $this->refreshThreads($msgs->pluck('thread_id'));

        // IMAP: agrupado por carpeta de origen.
        $byPath = [];
        foreach ($msgs as $m) {
            $o = $origins[$m->id];
            if ($o['path'] !== null && $o['uid']) {
                $byPath[$o['path']][(int) $o['uid']] = $m;
            }
        }
        foreach ($byPath as $path => $byUid) {
            try {
                $map = $this->imap->move($account, $path, array_keys($byUid), $destination->path);
            } catch (\Throwable $e) {
                $this->failed('mover', $account, $e, ['type' => 'move', 'from' => $path, 'uids' => array_keys($byUid), 'to' => $destination->path]);

                continue;
            }
            foreach ($byUid as $oldUid => $m) {
                $newUid = $map[$oldUid] ?? null;
                if (! $newUid && $m->message_id) {
                    $newUid = $this->safeFindUid($account, $destination->path, $m->message_id);
                }
                $this->assignUid($m->id, $destination->id, $newUid);
            }
        }

        return $msgs->count();
    }

    /**
     * A la Papelera. Lo que ya está en la Papelera se borra definitivamente.
     *
     * @throws MailSendException si el buzón no tiene carpeta Papelera sincronizada
     */
    public function trash(EmailMessage|EmailThread $target): int
    {
        $account = $this->accountOf($target);
        $trash = $account->folderByRole('trash');
        if (! $trash) {
            throw new MailSendException('No se encontró la carpeta Papelera del buzón. Sincroniza las carpetas e inténtalo de nuevo.');
        }

        $msgs = $this->messagesOf($target);
        [$inTrash, $others] = $msgs->partition(fn (EmailMessage $m) => (int) $m->folder_id === (int) $trash->id);

        $count = 0;
        if ($inTrash->isNotEmpty()) {
            $count += $this->deleteMessages($inTrash);
        }
        if ($others->isNotEmpty()) {
            $count += $this->moveCollection($others, $trash);
        }

        return $count;
    }

    /**
     * Saca de la Papelera: los enviados vuelven a Enviados, los borradores a Borradores y
     * el resto a la Bandeja de entrada (no se guarda la carpeta original).
     */
    public function restore(EmailMessage|EmailThread $target): int
    {
        $account = $this->accountOf($target);
        $trash = $account->folderByRole('trash');
        $msgs = $this->messagesOf($target)->filter(fn (EmailMessage $m) => ! $trash || (int) $m->folder_id === (int) $trash->id);

        $count = 0;
        foreach ($msgs->groupBy(fn (EmailMessage $m) => $m->is_draft ? 'drafts' : ($m->direction === 'out' ? 'sent' : 'inbox')) as $role => $group) {
            $dest = $account->folderByRole($role) ?? $account->folderByRole('inbox');
            if (! $dest) {
                throw new MailSendException('No se encontró la Bandeja de entrada del buzón. Sincroniza las carpetas e inténtalo de nuevo.');
            }
            $count += $this->moveCollection($group, $dest);
        }

        return $count;
    }

    /** Borrado definitivo (BD + \Deleted + EXPUNGE). */
    public function deleteForever(EmailMessage|EmailThread $target): int
    {
        return $this->deleteMessages($this->messagesOf($target));
    }

    /**
     * Vacía la Papelera o el Spam (todo lo de la carpeta en el servidor, aunque no se haya importado).
     *
     * @throws MailSendException si la carpeta no es Papelera ni Spam
     */
    public function emptyFolder(EmailFolder $folder): int
    {
        if (! in_array($folder->role, ['trash', 'spam'], true)) {
            throw new MailSendException('Solo se pueden vaciar la Papelera y el Spam.');
        }
        $msgs = $folder->messages()->get();
        $count = $msgs->count();

        $threadIds = $msgs->pluck('thread_id');
        foreach ($msgs as $m) {
            $this->deleteLocal($m);
        }
        $folder->forceFill(['total_count' => 0, 'unread_count' => 0])->save();
        $this->refreshThreads($threadIds);

        $account = $folder->account;
        try {
            $this->imap->emptyFolder($account, $folder->path);
        } catch (\Throwable $e) {
            $this->failed('vaciar carpeta', $account, $e, ['type' => 'empty', 'path' => $folder->path]);
        }

        return $count;
    }

    // ── Copias en el buzón (Enviados / Borradores) ──────────────────────

    /**
     * APPEND del MIME a la carpeta del mensaje. Si falla, guarda el MIME en disco,
     * deja la nota PENDING_APPEND_NOTE y devuelve false (no lanza).
     */
    public function appendCopy(EmailMessage $message, string $raw, array $flags): bool
    {
        $folder = $message->folder;
        if (! $folder) {
            $this->storePendingRaw($message, $raw);

            return false;
        }
        $account = $message->account;

        try {
            $uid = $this->imap->append($account, $folder->path, $raw, $flags);
        } catch (\Throwable $e) {
            Log::warning('Correo: no se pudo guardar la copia en «' . $folder->path . '»', ['message_id' => $message->id, 'error' => $e->getMessage()]);
            $this->storePendingRaw($message, $raw);

            return false;
        }

        if (! $uid && $message->message_id) {
            $uid = $this->safeFindUid($account, $folder->path, $message->message_id);
        }
        $this->assignUid($message->id, $folder->id, $uid);
        $this->clearPendingRaw($message);

        return true;
    }

    /** Reintenta subir las copias pendientes (Enviados con \Seen, Borradores con \Draft). */
    public function retryPendingAppends(EmailAccount $account): int
    {
        $done = 0;
        $pending = EmailMessage::where('account_id', $account->id)
            ->where('direction', 'out')
            ->whereNull('uid')
            ->where('send_error', self::PENDING_APPEND_NOTE)
            ->limit(50)
            ->get();
        foreach ($pending as $m) {
            $raw = $this->pendingRaw($m);
            if ($raw === null) {
                continue;
            }
            if (! $m->folder_id) {
                $folder = $account->folderByRole($m->is_draft ? 'drafts' : 'sent');
                if (! $folder) {
                    continue;
                }
                $m->forceFill(['folder_id' => $folder->id])->save();
                $m->setRelation('folder', $folder);
            }
            if ($this->appendCopy($m, $raw, $m->is_draft ? ['\\Draft', '\\Seen'] : ['\\Seen'])) {
                $m->forceFill(['send_error' => null])->save();
                $done++;
            }
        }

        return $done;
    }

    /** Reintenta STORE / MOVE / EXPUNGE que fallaron. Devuelve cuántas operaciones se aplicaron. */
    public function retryPendingOps(EmailAccount $account): int
    {
        $key = $this->pendingKey($account);
        $ops = (array) Cache::get($key, []);
        if (! $ops) {
            return 0;
        }
        Cache::forget($key);

        $left = [];
        $done = 0;
        foreach ($ops as $op) {
            try {
                match ($op['type'] ?? null) {
                    'flags'  => $this->imap->setFlags($account, $op['path'], $op['uids'], $op['flags'], (bool) $op['value']),
                    'move'   => $this->imap->move($account, $op['from'], $op['uids'], $op['to']),
                    'delete' => $this->imap->delete($account, $op['path'], $op['uids']),
                    'empty'  => $this->imap->emptyFolder($account, $op['path']),
                    default  => null,
                };
                $done++;
            } catch (\Throwable $e) {
                $op['attempts'] = (int) ($op['attempts'] ?? 0) + 1;
                // Tras varios intentos se descarta (p. ej. el correo ya no existe en el servidor).
                if ($op['attempts'] < 10) {
                    $left[] = $op;
                }
            }
        }
        if ($left) {
            Cache::forever($key, array_merge($left, (array) Cache::get($key, [])));
        }

        return $done;
    }

    /** Operaciones IMAP pendientes (para mostrar estado en pantalla). */
    public function pendingOps(EmailAccount $account): array
    {
        return (array) Cache::get($this->pendingKey($account), []);
    }

    public function storePendingRaw(EmailMessage $message, string $raw): void
    {
        $path = UploadPath::full(self::PENDING_DIR . '/' . $message->id . '.eml');
        if (! is_dir(dirname($path))) {
            @mkdir(dirname($path), 0775, true);
        }
        @file_put_contents($path, $raw);
        $message->forceFill(['send_error' => self::PENDING_APPEND_NOTE])->save();
    }

    public function pendingRaw(EmailMessage $message): ?string
    {
        $path = UploadPath::full(self::PENDING_DIR . '/' . $message->id . '.eml');

        return is_file($path) ? (string) file_get_contents($path) : null;
    }

    public function clearPendingRaw(EmailMessage $message): void
    {
        $path = UploadPath::full(self::PENDING_DIR . '/' . $message->id . '.eml');
        if (is_file($path)) {
            @unlink($path);
        }
        if ($message->send_error === self::PENDING_APPEND_NOTE) {
            $message->forceFill(['send_error' => null])->save();
        }
    }

    /** Borra un UID del servidor (p. ej. versión anterior de un borrador) sin lanzar. */
    public function deleteRemote(EmailAccount $account, string $folderPath, int $uid): bool
    {
        try {
            $this->imap->delete($account, $folderPath, [$uid]);

            return true;
        } catch (\Throwable $e) {
            $this->failed('borrar', $account, $e, ['type' => 'delete', 'path' => $folderPath, 'uids' => [$uid]]);

            return false;
        }
    }

    /** Borra el mensaje de la BD (adjuntos en disco incluidos) y ajusta contadores/hilo. Sin IMAP. */
    public function deleteLocal(EmailMessage $message): void
    {
        foreach ($message->attachments as $att) {
            $path = $att->fullPath();
            if ($path && is_file($path)) {
                @unlink($path);
            }
        }
        $raw = UploadPath::full(self::PENDING_DIR . '/' . $message->id . '.eml');
        if (is_file($raw)) {
            @unlink($raw);
        }
        $message->delete();
    }

    /** Recalcula conversaciones; las que se quedaron sin mensajes se eliminan. */
    public function refreshThreads(iterable $threadIds): void
    {
        $ids = collect($threadIds)->filter()->unique()->values();
        foreach (EmailThread::whereIn('id', $ids)->get() as $thread) {
            if (! $thread->messages()->exists()) {
                $thread->delete();

                continue;
            }
            $thread->refreshAggregates();
            $starred = $thread->messages()->where('is_starred', true)->exists();
            if ($thread->is_starred !== $starred) {
                $thread->forceFill(['is_starred' => $starred])->save();
            }
        }
    }

    // ── Auxiliares ──────────────────────────────────────────────────────

    /** @return Collection<int,EmailMessage> */
    private function messagesOf(EmailMessage|EmailThread $target): Collection
    {
        if ($target instanceof EmailMessage) {
            return collect([$target->fresh() ?? $target]);
        }

        return EmailMessage::where('thread_id', $target->id)->orderBy('sent_at')->orderBy('id')->get();
    }

    private function accountOf(EmailMessage|EmailThread $target): EmailAccount
    {
        return $target->account ?? EmailAccount::findOrFail($target->account_id);
    }

    private function moveCollection(Collection $msgs, EmailFolder $destination): int
    {
        $count = 0;
        // Se agrupa por hilo para reutilizar move() (que acepta mensaje o hilo); aquí uno por uno.
        foreach ($msgs as $m) {
            $count += $this->move($m, $destination);
        }

        return $count;
    }

    private function deleteMessages(Collection $msgs): int
    {
        if ($msgs->isEmpty()) {
            return 0;
        }
        $account = EmailAccount::find($msgs->first()->account_id);
        $folders = EmailFolder::whereIn('id', $msgs->pluck('folder_id')->filter()->unique())->get()->keyBy('id');

        $byPath = [];
        foreach ($msgs as $m) {
            if ($m->uid && isset($folders[$m->folder_id])) {
                $byPath[$folders[$m->folder_id]->path][] = (int) $m->uid;
            }
        }
        foreach ($msgs->groupBy('folder_id') as $folderId => $group) {
            $this->adjustFolder($folderId ?: null, -$group->count(), -$group->where('is_read', false)->count());
        }
        $threadIds = $msgs->pluck('thread_id');
        foreach ($msgs as $m) {
            $this->deleteLocal($m);
        }
        $this->refreshThreads($threadIds);

        foreach ($byPath as $path => $uids) {
            try {
                $this->imap->delete($account, $path, $uids);
            } catch (\Throwable $e) {
                $this->failed('borrar', $account, $e, ['type' => 'delete', 'path' => $path, 'uids' => $uids]);
            }
        }

        return $msgs->count();
    }

    private function imapFlags(Collection $msgs, array $flags, bool $value): void
    {
        $folders = EmailFolder::whereIn('id', $msgs->pluck('folder_id')->filter()->unique())->get()->keyBy('id');
        $byPath = [];
        foreach ($msgs as $m) {
            if ($m->uid && isset($folders[$m->folder_id])) {
                $byPath[$folders[$m->folder_id]->path][] = (int) $m->uid;
            }
        }
        if (! $byPath) {
            return;
        }
        $account = EmailAccount::find($msgs->first()->account_id);
        foreach ($byPath as $path => $uids) {
            try {
                $this->imap->setFlags($account, $path, $uids, $flags, $value);
            } catch (\Throwable $e) {
                $this->failed('actualizar marcas', $account, $e, ['type' => 'flags', 'path' => $path, 'uids' => $uids, 'flags' => $flags, 'value' => $value]);
            }
        }
    }

    private function adjustFolder(?int $folderId, int $totalDelta, int $unreadDelta): void
    {
        if (! $folderId || ($totalDelta === 0 && $unreadDelta === 0)) {
            return;
        }
        $folder = EmailFolder::find($folderId);
        if (! $folder) {
            return;
        }
        $folder->forceFill([
            'total_count'  => max(0, (int) $folder->total_count + $totalDelta),
            'unread_count' => max(0, (int) $folder->unread_count + $unreadDelta),
        ])->save();
    }

    /** Guarda el UID nuevo salvo que ya lo tenga otro registro (la sincronización lo resolverá). */
    private function assignUid(int $messageId, int $folderId, ?int $uid): void
    {
        if (! $uid) {
            return;
        }
        $taken = EmailMessage::where('folder_id', $folderId)->where('uid', $uid)->where('id', '!=', $messageId)->exists();
        if (! $taken) {
            EmailMessage::whereKey($messageId)->update(['uid' => $uid]);
        }
    }

    private function safeFindUid(EmailAccount $account, string $path, string $messageId): ?int
    {
        try {
            return $this->imap->findUidByMessageId($account, $path, $messageId);
        } catch (\Throwable) {
            return null;
        }
    }

    private function failed(string $what, ?EmailAccount $account, \Throwable $e, array $op): void
    {
        Log::warning('Correo: no se pudo ' . $what . ' en el servidor IMAP; queda pendiente', [
            'account_id' => $account?->id,
            'op'         => $op,
            'error'      => Str::limit($e->getMessage(), 300),
        ]);
        if (! $account) {
            return;
        }
        $key = $this->pendingKey($account);
        $ops = (array) Cache::get($key, []);
        $ops[] = $op + ['attempts' => 0, 'at' => now()->toIso8601String()];
        Cache::forever($key, array_slice($ops, -self::MAX_PENDING_OPS));
    }

    private function pendingKey(EmailAccount $account): string
    {
        return 'mail:pending-imap-ops:' . $account->id;
    }
}
