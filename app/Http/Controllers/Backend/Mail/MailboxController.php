<?php

namespace App\Http\Controllers\Backend\Mail;

use App\Http\Controllers\Backend\Mail\Support\MailBodyRenderer;
use App\Http\Controllers\Backend\Mail\Support\MailboxQuery;
use App\Http\Controllers\Backend\Mail\Support\MailUi;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailFolder;
use App\Models\Mail\EmailLabel;
use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use App\Models\Quote;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\LeadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gestión de correos: cliente de 3 paneles (carpetas · conversaciones · lectura), acciones sobre
 * conversaciones (leído, destacar, mover, papelera, etiquetas, categoría, asignar, ligar a cliente /
 * proveedor / lead), cuerpo aislado, impresión, huella en vivo y «Sincronizar ahora».
 *
 * Las acciones que tocan el servidor IMAP pasan por App\Services\Mail\ImapActions (módulo ENVÍO) y la
 * sincronización por MailSyncService (módulo CORE); se resuelven por el contenedor (reemplazables en pruebas).
 */
class MailboxController extends Controller
{
    public const IMAP_ACTIONS = 'App\\Services\\Mail\\ImapActions';

    public const SYNC_SERVICE = 'App\\Services\\Mail\\MailSyncService';

    public const BULK_ACTIONS = ['read', 'unread', 'star', 'unstar', 'move', 'archive', 'trash', 'restore', 'spam', 'label_add', 'label_remove', 'category'];

    // ── Pantalla principal ─────────────────────────────────────────────

    public function index(Request $request)
    {
        $account = $this->account();
        if (! $account) {
            return view('admin.emails.empty', [
                'integrationsUrl' => $this->integrationsUrl(),
                'canConfigure'    => $request->user()->hasPermission('settings'),
            ]);
        }

        $mq = new MailboxQuery($account);
        $ctx = $mq->context($request);
        $filters = $this->filters($request);
        $threads = $mq->threads($ctx, $filters, (int) $request->user()->id, max(1, (int) $request->query('page', 1)));
        $folderCounts = $mq->folderCounts();

        $selected = null;
        $messages = collect();
        if ($request->filled('thread')) {
            $selected = EmailThread::query()->where('account_id', $account->id)->find((int) $request->query('thread'));
            if ($selected) {
                $messages = $mq->threadMessages($selected, $ctx);
                if ($messages->contains(fn ($m) => ! $m->is_read)) {
                    $this->markThreadRead($selected);
                    $messages = $mq->threadMessages($selected->refresh(), $ctx);
                    $folderCounts = $mq->folderCounts();
                }
                $selected->load(['labels:id,name,color', 'assignee:id,first_name,last_name', 'customer', 'supplier', 'lead']);
            }
        }

        return view('admin.emails.index', [
            'account'      => $account,
            'mq'           => $mq,
            'ctx'          => $ctx,
            'ctxParams'    => MailboxQuery::contextParams($ctx),
            'filters'      => $filters,
            'threads'      => $threads,
            'tree'         => MailUi::folderTree($mq->folders),
            'folderCounts' => $folderCounts,
            'side'         => $mq->sideCounts(),
            'labels'       => EmailLabel::query()->orderBy('sort_order')->orderBy('name')->get(),
            'users'        => User::query()->where('status', 'active')->orderBy('first_name')->get(['id', 'first_name', 'last_name']),
            'selected'     => $selected,
            'messages'     => $messages,
            'party'        => $selected ? $this->partyCard($selected) : null,
            'fingerprint'  => $mq->fingerprint($folderCounts),
            'importing'    => $mq->importing(),
            'importedCount' => $mq->importing() ? $mq->importedCount() : null,
            'integrationsUrl' => $this->integrationsUrl(),
            'pending'      => $this->pendingOps($account),
            'can'          => $this->abilities($request->user()),
        ]);
    }

    /** Huella ligera: conteos por carpeta + última actividad. La página la consulta cada 30 s. */
    public function live(): JsonResponse
    {
        $account = $this->account();
        if (! $account) {
            return response()->json(['fp' => null, 'account' => false])->header('Cache-Control', 'no-store');
        }
        $mq = new MailboxQuery($account);
        $counts = $mq->folderCounts();

        return response()->json([
            'fp'          => $mq->fingerprint($counts),
            'folders'     => $counts,
            'latest_at'   => optional($account->threads()->max('last_message_at'), fn ($v) => (string) $v),
            'synced'      => $account->last_synced_at ? 'hace ' . $account->last_synced_at->locale('es')->diffForHumans(null, true) : 'nunca',
            'importing'   => $mq->importing(),
            'imported'    => $mq->importing() ? $mq->importedCount() : null,
            'error'       => $account->last_error ? Str::limit($account->last_error, 200) : null,
        ])->header('Cache-Control', 'no-store');
    }

    /** «Sincronizar»: trae lo nuevo del buzón ahora mismo (lotes pequeños por carpeta). */
    public function sync(): JsonResponse
    {
        $account = $this->account();
        if (! $account) {
            return response()->json(['ok' => false, 'message' => 'No hay un buzón configurado.'], 422);
        }
        if (! class_exists(self::SYNC_SERVICE) && ! app()->bound(self::SYNC_SERVICE)) {
            return response()->json(['ok' => false, 'message' => 'La sincronización aún no está disponible.'], 503);
        }
        $lock = Cache::lock('mail-ui-sync-' . $account->id, 120);
        if (! $lock->get()) {
            return response()->json(['ok' => true, 'busy' => true, 'message' => 'Ya se está sincronizando; en un momento se verán los correos nuevos.']);
        }
        try {
            $r = (array) app(self::SYNC_SERVICE)->syncAccount($account, 50);
            $imported = (int) ($r['imported'] ?? 0);
            $errors = array_values((array) ($r['errors'] ?? []));

            return response()->json([
                'ok'       => true,
                'imported' => $imported,
                'updated'  => (int) ($r['updated'] ?? 0),
                'errors'   => $errors,
                'message'  => $imported > 0 ? ($imported === 1 ? '1 correo nuevo.' : "$imported correos nuevos.") : 'Todo al día.',
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gestión de correos: sincronización manual fallida', ['account' => $account->id, 'error' => $e->getMessage()]);

            return response()->json(['ok' => false, 'message' => 'No se pudo sincronizar: ' . Str::limit($e->getMessage(), 180)], 500);
        } finally {
            $lock->release();
        }
    }

    // ── Cuerpo aislado e impresión ─────────────────────────────────────

    /** Documento HTML del cuerpo de un mensaje para el iframe aislado (sandbox + CSP, sin scripts). */
    public function body(Request $request, EmailMessage $message): Response
    {
        $this->ensureAccount($message->account_id);
        $remote = $request->boolean('images');
        $message->loadMissing('attachments');

        $html = view('admin.emails.body', [
            'content' => MailBodyRenderer::render($message, $remote),
        ])->render();

        return response($html, 200, [
            'Content-Type'            => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => MailBodyRenderer::csp($remote),
            'X-Content-Type-Options'  => 'nosniff',
            'Referrer-Policy'         => 'no-referrer',
            'Cache-Control'           => 'private, max-age=300',
        ]);
    }

    public function print(Request $request, EmailThread $thread): Response
    {
        $this->ensureAccount($thread->account_id);
        $mq = new MailboxQuery($thread->account);
        $messages = $mq->threadMessages($thread, $mq->context($request));
        $nonce = Str::random(24);

        $html = view('admin.emails.print', [
            'thread'   => $thread,
            'messages' => $messages,
            'nonce'    => $nonce,
            'render'   => fn (EmailMessage $m) => MailBodyRenderer::render($m, true),
        ])->render();

        return response($html, 200, [
            'Content-Type'            => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data: https: http:; style-src 'unsafe-inline' https:; font-src data: https:; script-src 'nonce-$nonce'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'",
            'Referrer-Policy'         => 'no-referrer',
        ]);
    }

    // ── Acciones sobre conversaciones ──────────────────────────────────

    /** Acciones en lote (también las usa el lector con una sola conversación). */
    public function bulk(Request $request)
    {
        $account = $this->accountOrFail();
        $data = $request->validate([
            'ids'       => 'required|array|min:1|max:500',
            'ids.*'     => 'integer',
            'action'    => ['required', Rule::in(self::BULK_ACTIONS)],
            'folder_id' => ['nullable', 'integer', Rule::requiredIf($request->input('action') === 'move')],
            'label_id'  => ['nullable', 'integer', Rule::requiredIf(in_array($request->input('action'), ['label_add', 'label_remove'], true))],
            'category'  => ['nullable', 'string', 'max:30'],
            'ctx_folder' => ['nullable', 'integer'],
        ], [
            'ids.required'       => 'Selecciona al menos una conversación.',
            'folder_id.required' => 'Elige la carpeta destino.',
            'label_id.required'  => 'Elige la etiqueta.',
        ]);

        $threads = EmailThread::query()->where('account_id', $account->id)->whereIn('id', $data['ids'])->get();
        if ($threads->isEmpty()) {
            return $this->done($request, false, 'No se encontraron las conversaciones.', 404);
        }

        $action = $data['action'];
        $ctxFolder = ! empty($data['ctx_folder']) ? EmailFolder::query()->where('account_id', $account->id)->find((int) $data['ctx_folder']) : null;
        $n = $threads->count();
        $what = $n === 1 ? '1 conversación' : "$n conversaciones";

        try {
            switch ($action) {
                case 'read':
                case 'unread':
                    $threads->each(fn ($t) => $this->imap()->markRead($t, $action === 'read'));
                    $msg = $action === 'read' ? "$what marcada(s) como leída(s)." : "$what marcada(s) como no leída(s).";
                    break;
                case 'star':
                case 'unstar':
                    $threads->each(fn ($t) => $this->imap()->star($t, $action === 'star'));
                    $msg = $action === 'star' ? 'Destacado.' : 'Ya no está destacado.';
                    break;
                case 'move':
                case 'archive':
                case 'spam':
                    $folder = $action === 'move'
                        ? EmailFolder::query()->where('account_id', $account->id)->find((int) $data['folder_id'])
                        : $account->folderByRole($action === 'archive' ? 'archive' : 'spam');
                    if (! $folder) {
                        return $this->done($request, false, $action === 'move' ? 'La carpeta no existe.' : 'El buzón no tiene carpeta de ' . ($action === 'archive' ? 'Archivo' : 'Spam') . '.', 422);
                    }
                    $this->eachScoped($threads, $ctxFolder, $account, 'move', fn ($m) => $this->imap()->move($m, $folder));
                    $msg = "$what movida(s) a " . (new MailboxQuery($account))->folderLabel($folder) . '.';
                    break;
                case 'trash':
                    $this->eachScoped($threads, $ctxFolder, $account, 'trash', fn ($m) => $this->imap()->trash($m));
                    $msg = "$what enviada(s) a la Papelera.";
                    break;
                case 'restore':
                    $threads->each(fn ($t) => $this->imap()->restore($t));
                    $msg = "$what restaurada(s).";
                    break;
                case 'label_add':
                case 'label_remove':
                    $label = EmailLabel::find((int) $data['label_id']);
                    if (! $label) {
                        return $this->done($request, false, 'La etiqueta no existe.', 422);
                    }
                    foreach ($threads as $t) {
                        $action === 'label_add' ? $t->labels()->syncWithoutDetaching([$label->id]) : $t->labels()->detach($label->id);
                        $t->touch();
                    }
                    $msg = $action === 'label_add' ? "Etiqueta «{$label->name}» agregada." : "Etiqueta «{$label->name}» quitada.";
                    break;
                case 'category':
                    $cat = $this->normalizeCategory($data['category'] ?? null);
                    EmailThread::query()->whereIn('id', $threads->pluck('id'))->update(['category' => $cat, 'updated_at' => now()]);
                    $msg = $cat ? 'Clasificado como ' . (EmailThread::CATEGORIES[$cat] ?? $cat) . '.' : 'Sin clasificación.';
                    break;
                default:
                    $msg = 'Listo.';
            }
        } catch (\Throwable $e) {
            Log::warning('Gestión de correos: acción fallida', ['action' => $action, 'error' => $e->getMessage()]);

            return $this->done($request, false, $this->errorText($e, 'No se pudo completar'), 500);
        }

        return $this->done($request, true, $msg);
    }

    /** Eliminar definitivamente (servidor y sistema). Permiso emails,delete. */
    public function destroy(Request $request)
    {
        $account = $this->accountOrFail();
        $data = $request->validate(['ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer'], ['ids.required' => 'Selecciona al menos una conversación.']);
        $threads = EmailThread::query()->where('account_id', $account->id)->whereIn('id', $data['ids'])->get();
        $ctxFolder = $request->filled('ctx_folder') ? EmailFolder::query()->where('account_id', $account->id)->find((int) $request->input('ctx_folder')) : null;

        try {
            // Solo lo que está en la carpeta actual (Papelera / Spam): nunca los enviados del mismo hilo.
            $this->eachScoped($threads, $ctxFolder, $account, 'delete', fn ($m) => $this->imap()->deleteForever($m));
        } catch (\Throwable $e) {
            Log::warning('Gestión de correos: eliminación fallida', ['error' => $e->getMessage()]);

            return $this->done($request, false, $this->errorText($e, 'No se pudo eliminar'), 500);
        }
        $n = $threads->count();

        return $this->done($request, true, $n === 1 ? 'Conversación eliminada definitivamente.' : "$n conversaciones eliminadas definitivamente.");
    }

    /** Vaciar Papelera o Spam. */
    public function emptyFolder(Request $request, EmailFolder $folder)
    {
        $this->ensureAccount($folder->account_id);
        if (! in_array($folder->role, ['trash', 'spam'], true)) {
            return $this->done($request, false, 'Solo se pueden vaciar la Papelera y Spam.', 422);
        }
        try {
            $this->imap()->emptyFolder($folder);
        } catch (\Throwable $e) {
            return $this->done($request, false, $this->errorText($e, 'No se pudo vaciar'), 500);
        }

        return $this->done($request, true, $folder->displayName() . ' vaciada.');
    }

    public function assign(Request $request, EmailThread $thread)
    {
        $this->ensureAccount($thread->account_id);
        $data = $request->validate(['assigned_to' => 'nullable|integer|exists:users,id']);
        $thread->forceFill(['assigned_to' => $data['assigned_to'] ?? null])->save();
        $name = $thread->assignee ? trim($thread->assignee->first_name . ' ' . $thread->assignee->last_name) : null;

        return $this->done($request, true, $name ? "Asignado a $name." : 'Sin asignar.');
    }

    /** Ligar (o desligar con id vacío) la conversación a un cliente, proveedor o lead. */
    public function link(Request $request, EmailThread $thread)
    {
        $this->ensureAccount($thread->account_id);
        $data = $request->validate([
            'type' => 'required|in:cliente,proveedor,lead',
            'id'   => 'nullable|integer',
        ]);
        [$column, $model, $cat] = match ($data['type']) {
            'cliente'   => ['customer_id', Customer::class, 'cliente'],
            'proveedor' => ['supplier_id', Supplier::class, 'proveedor'],
            default     => ['lead_id', Lead::class, 'lead'],
        };
        $id = $data['id'] ?? null;
        if ($id && ! $model::query()->whereKey($id)->exists()) {
            return $this->done($request, false, 'No se encontró el registro a ligar.', 422);
        }
        $thread->{$column} = $id;
        if ($id && ! $thread->category) {
            $thread->category = $cat;
        }
        $thread->save();

        return $this->done($request, true, $id ? 'Conversación ligada.' : 'Conversación desligada.');
    }

    public function labels(Request $request, EmailThread $thread)
    {
        $this->ensureAccount($thread->account_id);
        $data = $request->validate(['label_ids' => 'nullable|array', 'label_ids.*' => 'integer|exists:email_labels,id']);
        $thread->labels()->sync($data['label_ids'] ?? []);
        $thread->touch();

        return $this->done($request, true, 'Etiquetas actualizadas.');
    }

    public function category(Request $request, EmailThread $thread)
    {
        $this->ensureAccount($thread->account_id);
        $data = $request->validate(['category' => 'nullable|string|max:30']);
        $cat = $this->normalizeCategory($data['category'] ?? null);
        $thread->forceFill(['category' => $cat])->save();

        return $this->done($request, true, $cat ? 'Clasificado como ' . (EmailThread::CATEGORIES[$cat] ?? $cat) . '.' : 'Sin clasificación.');
    }

    /** «Crear lead» desde un correo de alguien desconocido (Bandeja de leads, origen Correo). */
    public function createLead(Request $request, EmailThread $thread)
    {
        $this->ensureAccount($thread->account_id);
        if (! $request->user()->hasPermission('leads-inbox', 'create') && ! $request->user()->hasPermission('leads-inbox', 'edit')) {
            return $this->done($request, false, 'No tienes permiso para crear leads.', 403);
        }
        $data = $request->validate([
            'email'   => 'nullable|email|max:150',
            'name'    => 'nullable|string|max:150',
        ], ['email.email' => 'El correo del contacto no es válido.']);

        try {
            [$lead, $copied] = app(\App\Services\Mail\ThreadToLeadService::class)
                ->convert($thread, $request->user(), $data['email'] ?? null, $data['name'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return $this->done($request, false, $e->getMessage(), 422);
        }

        $url = route('admin.leads-inbox.index', ['lead' => $lead->id, 'inbox' => \App\Models\Lead::inboxOf($lead->source)]);
        $msg = 'Lead creado con ' . $copied . ' ' . ($copied === 1 ? 'correo' : 'correos') . ' de la conversación'
            . ($lead->source === 'correo' ? '; ya aparece en Inbox de correo.' : ' (el contacto ya tenía un lead abierto, quedó ligado a ese).');

        return $this->done($request, true, $msg, 200, ['lead_id' => $lead->id, 'lead_url' => $url, 'redirect' => $url]);
    }

    /** «Crear cliente» rápido con los datos del remitente (si el correo ya existe, se liga ese cliente). */
    public function createCustomer(Request $request, EmailThread $thread)
    {
        $this->ensureAccount($thread->account_id);
        if (! $request->user()->hasPermission('clients', 'create')) {
            return $this->done($request, false, 'No tienes permiso para crear clientes.', 403);
        }
        $data = $request->validate([
            'email'   => 'required|email|max:150',
            'name'    => 'required|string|max:200',
            'company' => 'nullable|string|max:150',
            'phone'   => 'nullable|string|max:30',
        ], [
            'email.required' => 'Falta el correo del cliente.',
            'email.email'    => 'El correo del cliente no es válido.',
            'name.required'  => 'Escribe el nombre del cliente.',
        ]);

        $email = strtolower(trim($data['email']));
        $customer = Customer::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        $created = false;
        if (! $customer) {
            [$first, $last] = array_pad(explode(' ', trim($data['name']), 2), 2, '');
            $customer = new Customer();
            $customer->forceFill([
                'first_name' => $first, 'last_name' => $last, 'email' => $email,
                'company' => $data['company'] ?? null, 'phone' => (string) ($data['phone'] ?? ''),
                'document_type' => '', 'source' => 'admin', 'status' => 'active', 'password_hash' => null,
            ])->save();
            $created = true;
        }
        $thread->forceFill(['customer_id' => $customer->id, 'category' => $thread->category ?: 'cliente'])->save();

        return $this->done($request, true, $created ? 'Cliente creado y ligado.' : 'Ya existía un cliente con ese correo; quedó ligado.', 200, ['customer_id' => $customer->id]);
    }

    // ── Apoyo ──────────────────────────────────────────────────────────

    /**
     * Aplica una acción a los mensajes de cada conversación que están en la carpeta que se está viendo
     * (como Outlook: mover desde Entrada no saca las respuestas de Enviados). Desde una vista inteligente
     * (destacados, etiqueta…) se toman todos los del hilo fuera de Papelera/Spam. Mandar a la Papelera
     * nunca toca lo que ya está en ella (ImapActions::trash lo borraría definitivamente).
     */
    private function eachScoped($threads, ?EmailFolder $ctxFolder, EmailAccount $account, string $op, callable $fn): void
    {
        $trash = $account->folderByRole('trash');
        $spam = $account->folderByRole('spam');
        foreach ($threads as $t) {
            $q = EmailMessage::query()->where('thread_id', $t->id)->where('account_id', $account->id);
            if ($ctxFolder && $ctxFolder->role === 'trash') {
                $q->where(fn ($w) => $w->where('folder_id', $ctxFolder->id)->orWhere('is_deleted', true));
            } elseif ($ctxFolder) {
                $q->where('folder_id', $ctxFolder->id)->where('is_deleted', false);
            } else {
                $ex = $op === 'delete' ? [] : array_filter([$trash?->id, $spam?->id]);
                $q->where('is_deleted', false);
                if ($ex) {
                    $q->where(fn ($w) => $w->whereNull('folder_id')->orWhereNotIn('folder_id', $ex));
                }
            }
            if ($op === 'trash' && $trash) {
                $q->where(fn ($w) => $w->whereNull('folder_id')->orWhere('folder_id', '!=', $trash->id));
            }
            foreach ($q->orderBy('id')->get() as $m) {
                $fn($m);
            }
        }
    }

    /** Los errores de los servicios de correo (MailSendException) ya vienen redactados para el usuario. */
    private function errorText(\Throwable $e, string $prefix): string
    {
        if (is_a($e, 'App\\Services\\Mail\\MailSendException')) {
            return $e->getMessage();
        }

        return $prefix . ': ' . Str::limit($e->getMessage(), 160);
    }

    /** Operaciones pendientes con el servidor IMAP (se reintentan en la siguiente sincronización). */
    private function pendingOps(EmailAccount $account): int
    {
        try {
            return class_exists(self::IMAP_ACTIONS) || app()->bound(self::IMAP_ACTIONS) ? count((array) $this->imap()->pendingOps($account)) : 0;
        } catch (\Throwable) {
            return 0;
        }
    }

    private function account(): ?EmailAccount
    {
        if (! Schema::hasTable('email_accounts')) {
            return null;
        }

        return EmailAccount::primary();
    }

    private function accountOrFail(): EmailAccount
    {
        return $this->account() ?? abort(404, 'No hay un buzón configurado.');
    }

    /** Solo el buzón activo (hoy uno): evita leer correos de otro buzón por ID. */
    private function ensureAccount(?int $accountId): void
    {
        $account = $this->account();
        abort_unless($account && (int) $accountId === (int) $account->id, 404);
    }

    private function imap(): object
    {
        if (! class_exists(self::IMAP_ACTIONS) && ! app()->bound(self::IMAP_ACTIONS)) {
            throw new \RuntimeException('Las acciones sobre el buzón aún no están disponibles.');
        }

        return app(self::IMAP_ACTIONS);
    }

    /** Abrir una conversación la marca como leída (en el sistema y en el servidor). */
    private function markThreadRead(EmailThread $thread): void
    {
        try {
            $this->imap()->markRead($thread, true);
        } catch (\Throwable $e) {
            Log::info('Gestión de correos: no se pudo marcar como leído', ['thread' => $thread->id, 'error' => $e->getMessage()]);
        }
    }

    private function normalizeCategory(?string $cat): ?string
    {
        $cat = trim((string) $cat);

        return $cat === '' ? null : Str::limit(Str::slug($cat, '_'), 30, '');
    }

    private function filters(Request $request): array
    {
        return [
            'q'      => Str::limit(trim((string) $request->query('q', '')), 120, ''),
            'unread' => $request->boolean('unread'),
            'attach' => $request->boolean('attach'),
            'cat'    => (string) $request->query('cat', ''),
            'mine'   => $request->boolean('mine'),
            'all'    => $request->boolean('all'),
        ];
    }

    private function abilities(User $user): array
    {
        return [
            'create' => $user->hasPermission('emails', 'create'),
            'edit'   => $user->hasPermission('emails', 'edit'),
            'delete' => $user->hasPermission('emails', 'delete'),
            'settings' => $user->hasPermission('settings'),
            'create_lead' => $user->hasPermission('leads-inbox', 'create') || $user->hasPermission('leads-inbox', 'edit'),
            'create_customer' => $user->hasPermission('clients', 'create'),
        ];
    }

    /** Integraciones > Correo > Buzón (lo agrega el módulo INTEGRACIONES). */
    private function integrationsUrl(): ?string
    {
        return Route::has('admin.integrations.index')
            ? route('admin.integrations.index', ['panel' => 'mail-imap', 'tab' => 'buzon'])
            : null;
    }

    /**
     * Ficha lateral del cliente / proveedor / lead ligado (o detectado por el remitente).
     *
     * @return array|null {type, id, name, company, email, phone, rfc, url, quotes[], orders[]}
     */
    private function partyCard(EmailThread $thread): ?array
    {
        if ($thread->customer) {
            $c = $thread->customer;
            $quotes = Quote::query()->where('customer_id', $c->id)->orderByDesc('id')->limit(5)->get(['id', 'quote_number', 'status', 'total', 'currency', 'created_at']);
            $orders = class_exists(SalesOrder::class) && Schema::hasTable('sales_orders')
                ? SalesOrder::query()->where('customer_id', $c->id)->orderByDesc('id')->limit(5)->get(['id', 'order_number', 'status', 'created_at'])
                : collect();

            return [
                'type' => 'cliente', 'type_label' => 'Cliente', 'id' => $c->id,
                'name' => trim($c->first_name . ' ' . $c->last_name) ?: ($c->company ?: $c->email),
                'company' => $c->company, 'email' => $c->email, 'phone' => $c->phone, 'rfc' => $c->rfc,
                'url' => Route::has('admin.clients.information') ? route('admin.clients.information', $c->id) : null,
                'quotes' => $quotes->map(fn ($q) => [
                    'label' => $q->quote_number ?: ('#' . $q->id),
                    'sub'   => Quote::statusLabel((string) $q->status) . ' · $' . number_format((float) $q->total, 2) . ($q->currency ? ' ' . $q->currency : ''),
                    'url'   => Route::has('admin.quotes.show') ? route('admin.quotes.show', $q->id) : null,
                ])->all(),
                'orders' => $orders->map(fn ($o) => [
                    'label' => $o->order_number ?: ('#' . $o->id),
                    'sub'   => (string) $o->status,
                    'url'   => Route::has('admin.sales-orders.show') ? route('admin.sales-orders.show', $o->id) : null,
                ])->all(),
            ];
        }
        if ($thread->supplier) {
            $s = $thread->supplier;

            return [
                'type' => 'proveedor', 'type_label' => 'Proveedor', 'id' => $s->id,
                'name' => $s->company_name ?: $s->contact_name, 'company' => $s->contact_name ? 'Contacto: ' . $s->contact_name : null,
                'email' => $s->email, 'phone' => $s->phone, 'rfc' => $s->rfc,
                'url' => Route::has('admin.suppliers.information') ? route('admin.suppliers.information', $s->id) : null,
                'quotes' => [], 'orders' => [],
            ];
        }
        if ($thread->lead) {
            $l = $thread->lead;

            return [
                'type' => 'lead', 'type_label' => 'Prospecto', 'id' => $l->id,
                'name' => $l->contact_name ?: $l->contact_email, 'company' => $l->contact_company,
                'email' => $l->contact_email, 'phone' => $l->contact_phone, 'rfc' => null,
                'url' => Route::has('admin.leads-inbox.show') ? route('admin.leads-inbox.show', $l->id) : null,
                'quotes' => [], 'orders' => [],
            ];
        }

        return null;
    }

    /** Respuesta JSON para fetch, o regreso con aviso para formularios normales. */
    private function done(Request $request, bool $ok, string $message, int $status = 200, array $extra = []): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['ok' => $ok, 'message' => $message] + $extra, $ok ? 200 : $status);
        }

        return back()->with($ok ? 'success' : 'error', $message);
    }
}
