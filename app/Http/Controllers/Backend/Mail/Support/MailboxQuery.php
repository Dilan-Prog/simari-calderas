<?php

namespace App\Http\Controllers\Backend\Mail\Support;

use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailFolder;
use App\Models\Mail\EmailLabel;
use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Consultas de la pantalla de Gestión de correos: contexto activo (carpeta, vista inteligente,
 * etiqueta o categoría), conteos del panel de carpetas y la lista paginada de conversaciones.
 *
 * Una conversación aparece en una carpeta si tiene al menos un mensaje no eliminado en esa
 * carpeta. La Papelera muestra lo que está en la carpeta Papelera y lo marcado como eliminado.
 */
class MailboxQuery
{
    public const PER_PAGE = 50;

    public const VIEWS = [
        'starred'     => 'Destacados',
        'unread'      => 'Sin leer',
        'attachments' => 'Con adjuntos',
    ];

    /** @var Collection<int, EmailFolder> */
    public Collection $folders;

    public ?EmailFolder $trash;

    public ?EmailFolder $spam;

    public function __construct(public EmailAccount $account)
    {
        $this->folders = $account->folders()->get();
        $this->trash = $this->folders->firstWhere('role', 'trash');
        $this->spam = $this->folders->firstWhere('role', 'spam');
    }

    // ── Contexto ────────────────────────────────────────────────────────

    /**
     * Lo que se está viendo según la URL: ?folder=ID | ?view=starred|unread|attachments | ?label=ID | ?category=clave.
     * Por omisión, la Bandeja de entrada.
     *
     * @return array{type:string, key:string|int|null, title:string, folder:?EmailFolder, label:?EmailLabel}
     */
    public function context(Request $request): array
    {
        if ($request->filled('view') && isset(self::VIEWS[$request->query('view')])) {
            $v = (string) $request->query('view');

            return ['type' => 'view', 'key' => $v, 'title' => self::VIEWS[$v], 'folder' => null, 'label' => null];
        }
        if ($request->filled('label') && ($label = EmailLabel::find((int) $request->query('label')))) {
            return ['type' => 'label', 'key' => $label->id, 'title' => $label->name, 'folder' => null, 'label' => $label];
        }
        if ($request->filled('category')) {
            $c = (string) $request->query('category');

            return ['type' => 'category', 'key' => $c, 'title' => EmailThread::CATEGORIES[$c] ?? ucfirst($c), 'folder' => null, 'label' => null];
        }
        $folder = $request->filled('folder') ? $this->folders->firstWhere('id', (int) $request->query('folder')) : null;
        $folder ??= $this->folders->firstWhere('role', 'inbox') ?? $this->folders->first();

        return [
            'type'   => 'folder',
            'key'    => $folder?->id,
            'title'  => $folder ? $this->folderLabel($folder) : 'Bandeja de entrada',
            'folder' => $folder,
            'label'  => null,
        ];
    }

    public function folderLabel(EmailFolder $folder): string
    {
        foreach (MailUi::folderTree(collect([$folder])) as $row) {
            return $row['label'];
        }

        return $folder->displayName();
    }

    /** Parámetros de URL que identifican el contexto (para armar enlaces). */
    public static function contextParams(array $ctx): array
    {
        return match ($ctx['type']) {
            'view'     => ['view' => $ctx['key']],
            'label'    => ['label' => $ctx['key']],
            'category' => ['category' => $ctx['key']],
            default    => $ctx['key'] ? ['folder' => $ctx['key']] : [],
        };
    }

    public function isTrashContext(array $ctx): bool
    {
        return $ctx['type'] === 'folder' && $ctx['folder'] && $ctx['folder']->role === 'trash';
    }

    /** Roles de carpeta donde la lista muestra destinatarios en vez de remitentes. */
    public function isOutgoingContext(array $ctx): bool
    {
        return $ctx['type'] === 'folder' && $ctx['folder'] && in_array($ctx['folder']->role, ['sent', 'drafts'], true);
    }

    /** IDs de carpetas que no cuentan en las vistas inteligentes (Papelera y Spam). */
    private function excludedFolderIds(): array
    {
        return array_values(array_filter([$this->trash?->id, $this->spam?->id]));
    }

    /**
     * Restringe una consulta de email_messages a los mensajes del contexto.
     *
     * @param  Builder|QueryBuilder  $q
     */
    public function applyMessageScope($q, array $ctx, string $t = 'email_messages'): void
    {
        $q->where("$t.account_id", $this->account->id);

        if ($this->isTrashContext($ctx)) {
            $trashId = $ctx['folder']->id;
            $q->where(fn ($w) => $w->where("$t.folder_id", $trashId)->orWhere("$t.is_deleted", true));

            return;
        }

        $q->where("$t.is_deleted", false);

        if ($ctx['type'] === 'folder') {
            $ctx['folder'] ? $q->where("$t.folder_id", $ctx['folder']->id) : $q->whereRaw('1 = 0');

            return;
        }

        if ($ex = $this->excludedFolderIds()) {
            $q->where(fn ($w) => $w->whereNull("$t.folder_id")->orWhereNotIn("$t.folder_id", $ex));
        }

        if ($ctx['type'] === 'view') {
            match ($ctx['key']) {
                'unread'      => $q->where("$t.is_read", false)->where("$t.direction", 'in')->where("$t.is_draft", false),
                'attachments' => $q->where("$t.has_attachments", true),
                default       => null, // destacados: se filtra a nivel conversación
            };
        }
    }

    // ── Lista de conversaciones ─────────────────────────────────────────

    /**
     * @param  array{q?:string, unread?:bool, attach?:bool, cat?:string, mine?:bool, all?:bool}  $f
     */
    public function threads(array $ctx, array $f, int $userId, int $page = 1): LengthAwarePaginator
    {
        $search = trim((string) ($f['q'] ?? ''));
        // «Buscar en todo el buzón»: la búsqueda ignora la carpeta (menos la Papelera).
        $msgCtx = ($search !== '' && ! empty($f['all']))
            ? ['type' => 'view', 'key' => 'all', 'title' => '', 'folder' => null, 'label' => null]
            : $ctx;

        $q = EmailThread::query()
            ->where('email_threads.account_id', $this->account->id)
            ->whereExists(function (QueryBuilder $m) use ($msgCtx, $f, $search) {
                $m->select(DB::raw(1))->from('email_messages')->whereColumn('email_messages.thread_id', 'email_threads.id');
                $this->applyMessageScope($m, $msgCtx);
                if (! empty($f['unread'])) {
                    $m->where('email_messages.is_read', false)->where('email_messages.direction', 'in');
                }
                if (! empty($f['attach'])) {
                    $m->where('email_messages.has_attachments', true);
                }
                if ($search !== '') {
                    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
                    $m->where(function ($w) use ($like) {
                        $w->where('email_messages.subject', 'like', $like)
                            ->orWhere('email_messages.from_email', 'like', $like)
                            ->orWhere('email_messages.from_name', 'like', $like)
                            ->orWhere('email_messages.to', 'like', $like)
                            ->orWhere('email_messages.cc', 'like', $like)
                            ->orWhere('email_messages.text_body', 'like', $like);
                    });
                }
            });

        if ($ctx['type'] === 'view' && $ctx['key'] === 'starred') {
            $q->where(fn ($w) => $w->where('email_threads.is_starred', true)->orWhereExists(function (QueryBuilder $m) {
                $m->select(DB::raw(1))->from('email_messages')->whereColumn('email_messages.thread_id', 'email_threads.id')
                    ->where('email_messages.is_starred', true)->where('email_messages.is_deleted', false);
            }));
        }
        if ($ctx['type'] === 'label') {
            $q->whereExists(fn (QueryBuilder $l) => $l->select(DB::raw(1))->from('email_label_thread')
                ->whereColumn('email_label_thread.thread_id', 'email_threads.id')->where('email_label_thread.label_id', $ctx['key']));
        }
        if ($ctx['type'] === 'category') {
            $q->where('email_threads.category', $ctx['key']);
        }
        if (! empty($f['cat'])) {
            $q->where('email_threads.category', $f['cat']);
        }
        if (! empty($f['mine'])) {
            $q->where('email_threads.assigned_to', $userId);
        }

        $page = $q->orderByDesc('email_threads.last_message_at')->orderByDesc('email_threads.id')
            ->with([
                'labels:id,name,color',
                'customer:id,first_name,last_name,company',
                'supplier:id,company_name,contact_name',
                'lead:id,contact_name,contact_company',
                'assignee:id,first_name,last_name',
            ])
            ->paginate(self::PER_PAGE, ['email_threads.*'], 'page', $page);

        $this->decorate($page->getCollection(), $msgCtx, $ctx);

        return $page;
    }

    /**
     * Agrega a cada conversación lo que la fila necesita según la carpeta: remitentes (o destinatarios en
     * Enviados/Borradores), último mensaje de la carpeta, no leídos, adjuntos y destacado.
     *
     * @param  Collection<int, EmailThread>  $threads
     */
    private function decorate(Collection $threads, array $msgCtx, array $ctx): void
    {
        if ($threads->isEmpty()) {
            return;
        }
        $q = EmailMessage::query()->whereIn('thread_id', $threads->pluck('id'));
        $this->applyMessageScope($q, $msgCtx);
        $msgs = $q->orderBy('sent_at')->orderBy('id')
            ->get(['id', 'thread_id', 'folder_id', 'from_email', 'from_name', 'to', 'subject', 'snippet', 'sent_at', 'is_read', 'is_starred',
                'has_attachments', 'direction', 'is_draft', 'is_bounce'])
            ->groupBy('thread_id');

        $outgoing = $this->isOutgoingContext($ctx);
        $own = strtolower($this->account->email);

        foreach ($threads as $t) {
            $list = $msgs->get($t->id, collect());
            $last = $list->last();
            if ($outgoing) {
                $people = collect((array) $last?->to)->map(fn ($r) => MailUi::who($r['name'] ?? null, $r['email'] ?? null))->filter()->unique()->values();
                $people = $people->isEmpty() ? '(sin destinatarios)' : 'Para: ' . $people->take(3)->implode(', ');
                $avatarKey = $last?->to[0]['email'] ?? '';
                $avatarName = $last?->to[0]['name'] ?? $avatarKey;
            } else {
                $senders = $list->map(fn ($m) => strtolower((string) $m->from_email) === $own ? 'Yo' : MailUi::who($m->from_name, $m->from_email))
                    ->filter()->reverse()->unique()->values();
                $people = $senders->take(3)->implode(', ') ?: '(sin remitente)';
                $firstIn = $list->reverse()->first(fn ($m) => strtolower((string) $m->from_email) !== $own) ?? $last;
                $avatarKey = $firstIn?->from_email;
                $avatarName = MailUi::who($firstIn?->from_name, $firstIn?->from_email);
            }
            $t->setAttribute('row_people', $people);
            $t->setAttribute('row_count', $list->count());
            $t->setAttribute('row_avatar_key', (string) $avatarKey);
            $t->setAttribute('row_avatar_name', (string) $avatarName);
            $t->setAttribute('row_subject', $t->subject ?: ($last?->subject ?: '(sin asunto)'));
            $t->setAttribute('row_snippet', $last?->snippet ?: $t->snippet);
            $t->setAttribute('row_at', $last?->sent_at ?? $t->last_message_at);
            $t->setAttribute('row_unread', $list->contains(fn ($m) => ! $m->is_read && $m->direction === 'in' && ! $m->is_draft));
            $t->setAttribute('row_attach', $list->contains('has_attachments', true) || ($list->isEmpty() && $t->has_attachments));
            $t->setAttribute('row_starred', $t->is_starred || $list->contains('is_starred', true));
            $t->setAttribute('row_draft', $list->contains('is_draft', true));
            $t->setAttribute('row_bounce', $list->contains('is_bounce', true));
        }
    }

    // ── Conteos del panel izquierdo ────────────────────────────────────

    /** @return array<int, array{total:int, unread:int}> por carpeta (mensajes locales no eliminados). */
    public function folderCounts(): array
    {
        $rows = DB::table('email_messages')
            ->where('account_id', $this->account->id)
            ->where('is_deleted', false)
            ->whereNotNull('folder_id')
            ->groupBy('folder_id')
            ->selectRaw('folder_id, COUNT(*) as total, SUM(CASE WHEN is_read = 0 AND direction = ? AND is_draft = 0 THEN 1 ELSE 0 END) as unread', ['in'])
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->folder_id] = ['total' => (int) $r->total, 'unread' => (int) $r->unread];
        }
        if ($this->trash) {
            // La papelera incluye lo marcado como eliminado en otras carpetas.
            $out[$this->trash->id] = [
                'total'  => (int) DB::table('email_messages')->where('account_id', $this->account->id)
                    ->where(fn ($w) => $w->where('folder_id', $this->trash->id)->orWhere('is_deleted', true))->count(),
                'unread' => $out[$this->trash->id]['unread'] ?? 0,
            ];
        }

        return $out;
    }

    /** Conteos de vistas inteligentes, categorías y etiquetas (en conversaciones). */
    public function sideCounts(): array
    {
        $ex = $this->excludedFolderIds();
        $alive = function (QueryBuilder $m) use ($ex) {
            $m->select(DB::raw(1))->from('email_messages')->whereColumn('email_messages.thread_id', 'email_threads.id')
                ->where('email_messages.is_deleted', false);
            if ($ex) {
                $m->where(fn ($w) => $w->whereNull('email_messages.folder_id')->orWhereNotIn('email_messages.folder_id', $ex));
            }
        };
        $base = fn () => DB::table('email_threads')->where('email_threads.account_id', $this->account->id)->whereExists($alive);

        $views = [
            'starred' => (clone $base())->where(fn ($w) => $w->where('is_starred', true)->orWhereExists(fn ($m) => $m->select(DB::raw(1))
                ->from('email_messages')->whereColumn('email_messages.thread_id', 'email_threads.id')->where('email_messages.is_starred', true)
                ->where('email_messages.is_deleted', false)))->count(),
            'unread' => (clone $base())->whereExists(function (QueryBuilder $m) use ($ex) {
                $m->select(DB::raw(1))->from('email_messages')->whereColumn('email_messages.thread_id', 'email_threads.id')
                    ->where('email_messages.is_deleted', false)->where('email_messages.is_read', false)
                    ->where('email_messages.direction', 'in')->where('email_messages.is_draft', false);
                if ($ex) {
                    $m->where(fn ($w) => $w->whereNull('email_messages.folder_id')->orWhereNotIn('email_messages.folder_id', $ex));
                }
            })->count(),
            'attachments' => (clone $base())->where('has_attachments', true)->count(),
        ];

        $categories = (clone $base())->whereNotNull('category')->groupBy('category')
            ->selectRaw('category, COUNT(*) as n')->pluck('n', 'category')->map(fn ($n) => (int) $n)->all();

        $labelCounts = DB::table('email_label_thread')
            ->join('email_threads', 'email_threads.id', '=', 'email_label_thread.thread_id')
            ->where('email_threads.account_id', $this->account->id)
            ->whereExists($alive)
            ->groupBy('email_label_thread.label_id')
            ->selectRaw('email_label_thread.label_id, COUNT(*) as n')
            ->pluck('n', 'label_id')->map(fn ($n) => (int) $n)->all();

        return ['views' => $views, 'categories' => $categories, 'labels' => $labelCounts];
    }

    /** Huella barata de la actividad del buzón (para refrescar en vivo). */
    public function fingerprint(array $folderCounts): string
    {
        $maxMsg = DB::table('email_messages')->where('account_id', $this->account->id)->max('updated_at');
        $maxThread = DB::table('email_threads')->where('account_id', $this->account->id)->max('updated_at');
        $maxId = DB::table('email_messages')->where('account_id', $this->account->id)->max('id');

        return md5(json_encode([$folderCounts, $maxMsg, $maxThread, $maxId]));
    }

    /** Primera importación en curso: el buzón aún no termina su primera sincronización. */
    public function importing(): bool
    {
        return $this->account->last_synced_at === null;
    }

    public function importedCount(): int
    {
        return (int) DB::table('email_messages')->where('account_id', $this->account->id)->count();
    }

    // ── Lectura ────────────────────────────────────────────────────────

    /** Mensajes visibles de una conversación según el contexto (en Papelera: también los eliminados). */
    public function threadMessages(EmailThread $thread, array $ctx): Collection
    {
        $q = $thread->messages()->with('attachments');
        if (! $this->isTrashContext($ctx)) {
            $q->where('is_deleted', false);
            if ($this->trash) {
                $q->where(fn ($w) => $w->whereNull('folder_id')->orWhere('folder_id', '!=', $this->trash->id));
            }
        }
        $msgs = $q->get();

        // Si todo el hilo está en la papelera y se abrió desde otra vista, se muestra igual.
        return $msgs->isEmpty() ? $thread->messages()->with('attachments')->get() : $msgs;
    }
}
