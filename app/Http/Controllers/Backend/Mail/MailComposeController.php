<?php

namespace App\Http\Controllers\Backend\Mail;

use App\Http\Controllers\Backend\Mail\Support\MailBodyRenderer;
use App\Http\Controllers\Backend\Mail\Support\MailUi;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\EmailTemplate;
use App\Models\Lead;
use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailAttachment;
use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use App\Models\Quote;
use App\Models\Supplier;
use App\Services\EmailTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Redactar, responder, responder a todos, reenviar y editar borradores.
 *
 * - Envío: App\Services\Mail\MailSender::send (módulo ENVÍO) — SMTP del buzón, firma, Enviados.
 * - Borradores: App\Services\Mail\MailDraftService::save / discard (autoguardado cada 10 s).
 * - Autocompletado de destinatarios: MailContactSearchController (ContactMatcher::search).
 * - Plantillas: App\Services\EmailTemplateService con los datos del cliente elegido.
 *
 * La cita del original (respuesta / reenvío) y la firma las agrega MailSender (MimeBuilder) con sus
 * marcadores <!--mail-quote--> y <!--mail-signature-->; el editor solo lleva lo que se escribe
 * («Incluir mensaje original» = include_quote). Al reabrir un borrador (que ya trae firma y cita) se
 * separan: la cita viaja aparte (quoted_html, con su marcador) y la firma se vuelve a poner al enviar.
 */
class MailComposeController extends Controller
{
    public const SENDER = 'App\\Services\\Mail\\MailSender';

    public const DRAFTS = 'App\\Services\\Mail\\MailDraftService';

    public const MATCHER = 'App\\Services\\Mail\\ContactMatcher';

    public const MAX_TOTAL_BYTES = 25 * 1024 * 1024;

    public const QUOTE_MARKER = '<!--mail-quote-->';

    public const SIGNATURE_MARKER = '<!--mail-signature-->';

    // ── Pantalla ───────────────────────────────────────────────────────

    public function create(Request $request)
    {
        $account = $this->accountOrFail();
        $mode = in_array($request->query('mode'), ['reply', 'reply_all', 'forward'], true) ? $request->query('mode') : 'new';

        $c = [
            'mode' => $mode, 'to' => [], 'cc' => [], 'bcc' => [], 'subject' => '', 'html' => '', 'quoted_html' => '',
            'quote_source_id' => null, 'in_reply_to_message_id' => null, 'forward_of_message_id' => null, 'draft_id' => null, 'thread_id' => null,
            'keep' => [], 'party' => null,
        ];

        if ($request->filled('draft')) {
            $draft = EmailMessage::query()->where('account_id', $account->id)->where('is_draft', true)->findOrFail((int) $request->query('draft'));
            $this->fillFromDraft($c, $draft);
        } elseif ($mode !== 'new' && $request->filled('message')) {
            $source = EmailMessage::query()->where('account_id', $account->id)->with('attachments')->findOrFail((int) $request->query('message'));
            $this->fillFromSource($c, $source, $mode, $account);
        } else {
            if ($request->filled('to') && filter_var((string) $request->query('to'), FILTER_VALIDATE_EMAIL)) {
                $c['to'][] = ['email' => strtolower((string) $request->query('to')), 'name' => (string) $request->query('name', '')];
            }
            $c['subject'] = Str::limit((string) $request->query('subject', ''), 300, '');
        }

        // Cliente / proveedor / lead del hilo o del primer destinatario (para la ficha e «Insertar datos»).
        $c['party'] = $this->initialParty($c, $request);

        return view('admin.emails.compose', [
            'account'   => $account,
            'c'         => $c,
            'from'      => ($account->from_name ?: $account->name) . ' <' . $account->email . '>',
            'signature' => $account->signature_html ? MailBodyRenderer::sanitize((string) $account->signature_html, true) : '',
            'templates' => Schema::hasTable('email_templates') ? EmailTemplate::general()->orderBy('name')->get(['id', 'name']) : collect(),
            'backUrl'   => $this->backUrl($request),
            'maxBytes'  => self::MAX_TOTAL_BYTES,
        ]);
    }

    // ── Datos auxiliares (JSON) ────────────────────────────────────────

    /** Plantilla con las variables del cliente / proveedor / lead elegido (y cotización opcional). */
    public function template(Request $request, EmailTemplateService $service): JsonResponse
    {
        $data = $request->validate([
            'template_id' => 'required|integer|exists:email_templates,id',
            'type'        => 'nullable|in:cliente,proveedor,lead',
            'id'          => 'nullable|integer',
            'quote_id'    => 'nullable|integer',
        ]);
        $tpl = EmailTemplate::findOrFail($data['template_id']);
        $recipient = $this->recipientFor($data['type'] ?? null, $data['id'] ?? null);
        $quote = ! empty($data['quote_id']) ? Quote::find($data['quote_id']) : null;
        $r = $service->render($tpl, $recipient, null, $quote);

        return response()->json(['subject' => trim((string) $r['subject']), 'html' => (string) $r['html']]);
    }

    /** Cotizaciones del cliente para «Adjuntar cotización». */
    public function quotes(Request $request): JsonResponse
    {
        $data = $request->validate(['customer_id' => 'nullable|integer', 'q' => 'nullable|string|max:60']);
        // Solo quien puede ver cotizaciones puede adjuntarlas (MailSender no lo restringe).
        if (! $request->user()->hasPermission('quotes')) {
            return response()->json(['items' => [], 'message' => 'No tienes permiso para ver cotizaciones.'], 403);
        }
        $q = Quote::query()->orderByDesc('id')->limit(20);
        if (! empty($data['customer_id'])) {
            $q->where('customer_id', $data['customer_id']);
        } elseif (empty($data['q'])) {
            return response()->json(['items' => []]);
        }
        if (! empty($data['q'])) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $data['q']) . '%';
            $q->where(fn ($w) => $w->where('quote_number', 'like', $like)->orWhere('guest_name', 'like', $like)->orWhere('guest_company', 'like', $like));
        }

        return response()->json(['items' => $q->get(['id', 'quote_number', 'status', 'total', 'currency', 'created_at', 'guest_name', 'customer_id'])
            ->map(fn (Quote $qt) => [
                'id'     => $qt->id,
                'number' => $qt->quote_number ?: ('#' . $qt->id),
                'status' => Quote::statusLabel((string) $qt->status),
                'total'  => '$' . number_format((float) $qt->total, 2) . ($qt->currency ? ' ' . $qt->currency : ''),
                'date'   => optional($qt->created_at)->format('d/m/Y'),
            ])->values()]);
    }

    /** Ficha del cliente / proveedor / lead para la tarjeta del redactor e «Insertar datos». */
    public function party(Request $request): JsonResponse
    {
        $data = $request->validate(['type' => 'required|in:cliente,proveedor,lead', 'id' => 'required|integer']);
        $card = $this->partyData($data['type'], (int) $data['id']);
        abort_unless($card, 404);

        return response()->json($card);
    }

    // ── Borradores ─────────────────────────────────────────────────────

    public function saveDraft(Request $request): JsonResponse
    {
        $account = $this->accountOrFail();
        $data = $this->payload($request, $account, false);
        $draft = null;
        if (! empty($data['draft_id'])) {
            $draft = EmailMessage::query()->where('account_id', $account->id)->where('is_draft', true)->find($data['draft_id']);
        }
        if (! class_exists(self::DRAFTS) && ! app()->bound(self::DRAFTS)) {
            return response()->json(['ok' => false, 'message' => 'Los borradores aún no están disponibles.'], 503);
        }
        try {
            $saved = app(self::DRAFTS)->save($account, $data, $request->user(), $draft);
        } catch (\Throwable $e) {
            Log::warning('Gestión de correos: borrador no guardado', ['error' => $e->getMessage()]);
            $msg = is_a($e, 'App\\Services\\Mail\\MailSendException') ? $e->getMessage() : 'No se pudo guardar el borrador: ' . Str::limit($e->getMessage(), 160);

            return response()->json(['ok' => false, 'message' => $msg], 422);
        }

        return response()->json(['ok' => true, 'id' => $saved->id, 'saved_at' => now()->format('H:i'), 'message' => 'Borrador guardado ' . now()->format('H:i') . '.']);
    }

    public function discardDraft(Request $request, EmailMessage $message): JsonResponse
    {
        $account = $this->accountOrFail();
        abort_unless((int) $message->account_id === (int) $account->id && $message->is_draft, 404);
        try {
            app(self::DRAFTS)->discard($message);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'No se pudo descartar: ' . Str::limit($e->getMessage(), 160)], 500);
        }

        return response()->json(['ok' => true, 'message' => 'Borrador descartado.']);
    }

    // ── Enviar ─────────────────────────────────────────────────────────

    public function send(Request $request)
    {
        $account = $this->accountOrFail();
        $data = $this->payload($request, $account, true);

        if (! class_exists(self::SENDER) && ! app()->bound(self::SENDER)) {
            return $this->fail($request, 'El envío aún no está disponible.', 503);
        }
        try {
            $sent = app(self::SENDER)->send($account, $data, $request->user());
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('Gestión de correos: envío fallido', ['error' => $e->getMessage()]);
            // MailSendException ya trae el mensaje en español, listo para mostrarse.
            $msg = is_a($e, 'App\\Services\\Mail\\MailSendException') ? $e->getMessage() : 'No se pudo enviar: ' . Str::limit($e->getMessage(), 220);

            return $this->fail($request, $msg, 422);
        }
        if (($sent->send_status ?? null) === 'failed') {
            return $this->fail($request, 'No se pudo enviar: ' . Str::limit((string) ($sent->send_error ?: 'error del servidor de correo'), 220), 500);
        }

        $sentFolder = $account->folderByRole('sent');
        $redirect = route('admin.emails.index', array_filter([
            'folder' => $sentFolder?->id,
            'thread' => $sent->thread_id,
        ]));

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['ok' => true, 'message' => 'Correo enviado.', 'id' => $sent->id, 'redirect' => $redirect]);
        }

        return redirect($redirect)->with('success', 'Correo enviado.');
    }

    // ── Validación y armado del arreglo para MailSender / MailDraftService ──

    /**
     * Valida el formulario y arma $data según el contrato de MailSender::send / MailDraftService::save.
     * Los destinatarios llegan como to[] = "Nombre <correo>" (o arreglos {email,name}).
     */
    private function payload(Request $request, EmailAccount $account, bool $sending): array
    {
        $request->validate([
            'subject'                => 'nullable|string|max:500',
            'html'                   => 'nullable|string|max:3000000',
            'quoted_html'            => 'nullable|string|max:5000000',
            'include_quote'          => 'nullable|boolean',
            'in_reply_to_message_id' => 'nullable|integer',
            'forward_of_message_id'  => 'nullable|integer',
            'draft_id'               => 'nullable|integer',
            'thread_id'              => 'nullable|integer',
            'attachments'            => 'nullable|array|max:20',
            'attachments.*'          => 'file|max:25600',
            'keep_attachment_ids'    => 'nullable|array|max:50',
            'keep_attachment_ids.*'  => 'integer',
            'quote_ids'              => 'nullable|array|max:10',
            'quote_ids.*'            => 'integer|exists:quotes,id',
        ], [
            'attachments.*.max'  => 'Cada archivo puede pesar hasta 25 MB.',
            'attachments.*.file' => 'No se pudo subir uno de los archivos.',
            'attachments.max'    => 'Puedes adjuntar hasta 20 archivos.',
            'quote_ids.*.exists' => 'Una de las cotizaciones ya no existe.',
            'subject.max'        => 'El asunto es demasiado largo.',
        ]);

        $errors = [];
        $lists = [];
        foreach (['to' => 'Para', 'cc' => 'CC', 'bcc' => 'CCO'] as $field => $label) {
            [$list, $bad] = $this->parseRecipients($request->input($field));
            $lists[$field] = $list;
            if ($bad) {
                $errors[$field] = $bad;
            }
        }
        if ($sending && ! $errors && ! $lists['to'] && ! $lists['cc'] && ! $lists['bcc']) {
            $errors['to'] = 'Agrega al menos un destinatario en Para.';
        }
        if (count($lists['to']) + count($lists['cc']) + count($lists['bcc']) > 100) {
            $errors['to'] = 'Son demasiados destinatarios (máximo 100).';
        }

        // Adjuntos existentes (reenvío / borrador) solo de este buzón.
        $keepIds = array_values(array_unique(array_map('intval', (array) $request->input('keep_attachment_ids', []))));
        $kept = $keepIds
            ? EmailAttachment::query()->whereIn('id', $keepIds)->whereHas('message', fn ($m) => $m->where('account_id', $account->id))->get(['id', 'size'])
            : collect();
        if (count($keepIds) !== $kept->count()) {
            $errors['keep_attachment_ids'] = 'Uno de los adjuntos del correo original ya no está disponible.';
        }

        /** @var UploadedFile[] $files */
        $files = array_values(array_filter((array) $request->file('attachments', []), fn ($f) => $f instanceof UploadedFile));
        $total = $kept->sum('size') + array_sum(array_map(fn (UploadedFile $f) => (int) $f->getSize(), $files));
        if ($total > self::MAX_TOTAL_BYTES) {
            $errors['attachments'] = 'Los adjuntos suman ' . MailUi::size($total) . '; el máximo por correo es 25 MB.';
        }

        foreach (['in_reply_to_message_id', 'forward_of_message_id', 'draft_id'] as $ref) {
            if ($request->filled($ref) && ! EmailMessage::query()->where('account_id', $account->id)->whereKey((int) $request->input($ref))->exists()) {
                $errors[$ref] = 'El correo original ya no existe.';
            }
        }
        if ($request->filled('quote_ids') && ! $request->user()->hasPermission('quotes')) {
            $errors['quote_ids'] = 'No tienes permiso para adjuntar cotizaciones.';
        }
        if ($request->filled('thread_id') && ! EmailThread::query()->where('account_id', $account->id)->whereKey((int) $request->input('thread_id'))->exists()) {
            $errors['thread_id'] = 'La conversación ya no existe.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $html = (string) $request->input('html', '');
        // Cita de un borrador reabierto (ya trae su marcador; así no se duplica al enviar).
        $quoted = trim((string) $request->input('quoted_html', ''));
        if ($quoted !== '' && str_contains($quoted, self::QUOTE_MARKER)) {
            $html .= $quoted;
        }

        $data = [
            'to'          => $lists['to'],
            'cc'          => $lists['cc'],
            'bcc'         => $lists['bcc'],
            'subject'     => trim((string) $request->input('subject', '')),
            'html'        => $html,
            'text'        => $this->htmlToText($html),
            'attachments' => $files,
            'include_quote' => $request->has('include_quote') ? $request->boolean('include_quote') : true,
        ];
        foreach (['in_reply_to_message_id', 'forward_of_message_id', 'draft_id', 'thread_id'] as $ref) {
            if ($request->filled($ref)) {
                $data[$ref] = (int) $request->input($ref);
            }
        }
        if ($keepIds) {
            $data['keep_attachment_ids'] = $keepIds;
        }
        if ($request->filled('quote_ids')) {
            $data['quote_ids'] = array_values(array_unique(array_map('intval', (array) $request->input('quote_ids'))));
        }

        return $data;
    }

    /**
     * @return array{0: array<int, array{email:string, name:string}>, 1: ?string} lista válida y primer error en español
     */
    public function parseRecipients(mixed $value): array
    {
        $raw = [];
        if (is_string($value)) {
            $raw = preg_split('/[;,\n]+/', $value) ?: [];
        } elseif (is_array($value)) {
            foreach ($value as $v) {
                if (is_array($v)) {
                    $raw[] = ['email' => (string) ($v['email'] ?? ''), 'name' => (string) ($v['name'] ?? '')];
                } elseif (is_string($v)) {
                    $raw[] = $v;
                }
            }
        }

        $out = [];
        $seen = [];
        foreach ($raw as $item) {
            if (is_array($item)) {
                $email = trim($item['email']);
                $name = trim($item['name']);
            } else {
                $item = trim($item);
                if ($item === '') {
                    continue;
                }
                if (preg_match('/^(.*)<([^<>]+)>\s*$/u', $item, $m)) {
                    $name = trim($m[1], " \t\"'");
                    $email = trim($m[2]);
                } else {
                    $name = '';
                    $email = $item;
                }
            }
            if ($email === '') {
                continue;
            }
            if (preg_match('/[^\x00-\x7F]/', $email)) {
                return [$out, "La dirección «{$email}» no es válida: no puede llevar acentos, ñ ni otros caracteres especiales."];
            }
            if (preg_match('/\s/', $email)) {
                return [$out, "La dirección «{$email}» no es válida: no puede llevar espacios."];
            }
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return [$out, "La dirección «{$email}» no es una dirección de correo válida."];
            }
            $key = strtolower($email);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = ['email' => $key, 'name' => mb_substr(str_replace(["\r", "\n"], ' ', $name), 0, 150)];
        }

        return [$out, null];
    }

    // ── Prellenado ─────────────────────────────────────────────────────

    private function fillFromSource(array &$c, EmailMessage $src, string $mode, EmailAccount $account): void
    {
        $own = strtolower($account->email);
        $c['thread_id'] = $src->thread_id;
        $c['quote_source_id'] = $src->id;
        $subject = trim((string) $src->subject);
        $norm = fn (array $r) => ['email' => strtolower((string) ($r['email'] ?? '')), 'name' => (string) ($r['name'] ?? '')];

        if ($mode === 'forward') {
            $c['forward_of_message_id'] = $src->id;
            $c['subject'] = preg_match('/^\s*(rv|fw|fwd|reenv)\s*:/i', $subject) ? $subject : 'RV: ' . $subject;
            $c['keep'] = $src->attachments->where('is_inline', false)->map(fn ($a) => ['id' => $a->id, 'filename' => $a->filename, 'size' => (int) $a->size])->values()->all();

            return;
        }

        $c['in_reply_to_message_id'] = $src->id;
        $c['subject'] = preg_match('/^\s*(re|rv|res)\s*:/i', $subject) ? $subject : 'RE: ' . $subject;

        // A quién se responde: Reply-To, o el remitente; si el original lo envié yo, a sus destinatarios.
        $fromMe = strtolower((string) $src->from_email) === $own || $src->direction === 'out';
        if ($fromMe) {
            $to = array_map($norm, (array) $src->to);
        } elseif (! empty($src->reply_to)) {
            $to = array_map($norm, (array) $src->reply_to);
        } else {
            $to = [['email' => strtolower((string) $src->from_email), 'name' => (string) $src->from_name]];
        }
        $to = array_values(array_filter($to, fn ($r) => $r['email'] !== '' && $r['email'] !== $own));
        $c['to'] = $to;

        if ($mode === 'reply_all') {
            $skip = array_merge([$own], array_column($to, 'email'));
            $cc = [];
            foreach (array_merge($fromMe ? [] : (array) $src->to, (array) $src->cc) as $r) {
                $r = $norm((array) $r);
                if ($r['email'] !== '' && ! in_array($r['email'], $skip, true)) {
                    $cc[] = $r;
                    $skip[] = $r['email'];
                }
            }
            $c['cc'] = $cc;
        }
    }

    /** Reabre un borrador (MailDraftService::payloadFor): separa lo escrito, la firma y la cita. */
    private function fillFromDraft(array &$c, EmailMessage $draft): void
    {
        $p = (class_exists(self::DRAFTS) || app()->bound(self::DRAFTS))
            ? (array) app(self::DRAFTS)->payloadFor($draft)
            : ['draft_id' => $draft->id, 'to' => $draft->to, 'cc' => $draft->cc, 'bcc' => $draft->bcc, 'subject' => $draft->subject,
                'html' => $draft->html_body, 'in_reply_to_message_id' => null, 'thread_id' => $draft->thread_id, 'attachments' => []];
        $norm = fn ($list) => array_values(array_filter(array_map(fn ($r) => ['email' => strtolower((string) ($r['email'] ?? '')), 'name' => (string) ($r['name'] ?? '')], (array) $list), fn ($r) => $r['email'] !== ''));

        $c['draft_id'] = (int) $p['draft_id'];
        $c['thread_id'] = $p['thread_id'] ?? null;
        $c['to'] = $norm($p['to'] ?? []);
        $c['cc'] = $norm($p['cc'] ?? []);
        $c['bcc'] = $norm($p['bcc'] ?? []);
        $c['subject'] = (string) ($p['subject'] ?? '');
        $c['keep'] = array_map(fn ($a) => ['id' => (int) $a['id'], 'filename' => (string) $a['filename'], 'size' => (int) $a['size']], (array) ($p['attachments'] ?? []));
        if (! empty($p['in_reply_to_message_id'])) {
            $c['in_reply_to_message_id'] = (int) $p['in_reply_to_message_id'];
            $c['mode'] = 'reply';
        }

        [$c['html'], $c['quoted_html']] = self::splitDraftHtml((string) ($p['html'] ?: ($draft->text_body ? nl2br(e($draft->text_body)) : '')));
        $c['html'] = MailBodyRenderer::sanitize($c['html'], true);
    }

    /**
     * HTML de un borrador → [lo escrito (sin firma), la cita con su marcador].
     *
     * @return array{0:string, 1:string}
     */
    public static function splitDraftHtml(string $html): array
    {
        $quote = '';
        $qpos = strpos($html, self::QUOTE_MARKER);
        if ($qpos !== false) {
            $start = strrpos(substr($html, 0, $qpos), '<div');
            $start = $start === false ? $qpos : $start;
            $quote = substr($html, $start);
            $html = substr($html, 0, $start);
        }
        $spos = strpos($html, self::SIGNATURE_MARKER);
        if ($spos !== false) {
            $start = strrpos(substr($html, 0, $spos), '<div');
            $html = substr($html, 0, $start === false ? $spos : $start);
        }
        $html = preg_replace('#(\s*<br\s*/?>\s*)+$#i', '', $html);

        return [trim($html), $quote];
    }

    private function initialParty(array $c, Request $request): ?array
    {
        if ($request->filled('party_type') && $request->filled('party_id')) {
            return $this->partyData((string) $request->query('party_type'), (int) $request->query('party_id'));
        }
        if ($c['thread_id'] && ($t = EmailThread::find($c['thread_id']))) {
            if ($t->customer_id) {
                return $this->partyData('cliente', $t->customer_id);
            }
            if ($t->supplier_id) {
                return $this->partyData('proveedor', $t->supplier_id);
            }
            if ($t->lead_id) {
                return $this->partyData('lead', $t->lead_id);
            }
        }
        $first = $c['to'][0]['email'] ?? null;
        if ($first && (class_exists(self::MATCHER) || app()->bound(self::MATCHER))) {
            try {
                $m = (array) app(self::MATCHER)->match($first);
                foreach (['customer_id' => 'cliente', 'supplier_id' => 'proveedor', 'lead_id' => 'lead'] as $k => $type) {
                    if (! empty($m[$k])) {
                        return $this->partyData($type, (int) $m[$k]);
                    }
                }
            } catch (\Throwable) {
                // sin ficha
            }
        }

        return null;
    }

    /** @return array{type:string,type_label:string,id:int,name:string,company:?string,email:?string,phone:?string,rfc:?string,address:?string,url:?string}|null */
    private function partyData(string $type, int $id): ?array
    {
        if ($type === 'cliente' && ($c = Customer::find($id))) {
            $addr = $c->customer_addresses()->orderByDesc('is_default')->first();
            $address = $addr ? collect([$addr->address_line1, $addr->city, $addr->state, $addr->postal_code])->filter()->implode(', ') : null;

            return [
                'type' => 'cliente', 'type_label' => 'Cliente', 'id' => $c->id,
                'name' => trim($c->first_name . ' ' . $c->last_name), 'company' => $c->company, 'email' => $c->email,
                'phone' => $c->phone, 'rfc' => $c->rfc, 'address' => $address,
                'url' => Route::has('admin.clients.information') ? route('admin.clients.information', $c->id) : null,
            ];
        }
        if ($type === 'proveedor' && ($s = Supplier::find($id))) {
            return [
                'type' => 'proveedor', 'type_label' => 'Proveedor', 'id' => $s->id,
                'name' => (string) ($s->contact_name ?: $s->company_name), 'company' => $s->company_name, 'email' => $s->email,
                'phone' => $s->phone, 'rfc' => $s->rfc, 'address' => $s->address,
                'url' => Route::has('admin.suppliers.information') ? route('admin.suppliers.information', $s->id) : null,
            ];
        }
        if ($type === 'lead' && ($l = Lead::find($id))) {
            return [
                'type' => 'lead', 'type_label' => 'Prospecto', 'id' => $l->id,
                'name' => (string) $l->contact_name, 'company' => $l->contact_company, 'email' => $l->contact_email,
                'phone' => $l->contact_phone, 'rfc' => null, 'address' => null,
                'url' => Route::has('admin.leads-inbox.show') ? route('admin.leads-inbox.show', $l->id) : null,
            ];
        }

        return null;
    }

    /** Destinatario para las variables de plantilla: el cliente real o uno temporal con los datos del proveedor/lead. */
    private function recipientFor(?string $type, ?int $id): ?Customer
    {
        if (! $type || ! $id) {
            return null;
        }
        if ($type === 'cliente') {
            return Customer::find($id);
        }
        $p = $this->partyData($type, $id);
        if (! $p) {
            return null;
        }
        [$first, $last] = array_pad(explode(' ', trim((string) $p['name']), 2), 2, '');

        return (new Customer())->forceFill(['first_name' => $first, 'last_name' => $last, 'email' => $p['email'], 'company' => $p['company']]);
    }

    private function htmlToText(string $html): string
    {
        $html = preg_replace('/<(style|script|head)\b[^>]*>.*?<\/\1>/is', '', $html);
        $html = preg_replace('/<br\s*\/?>/i', "\n", $html);
        $html = preg_replace('/<\/(p|div|tr|h[1-6]|li|blockquote)>/i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', str_replace("\u{00A0}", ' ', $text));
        $text = preg_replace("/ *\n */", "\n", $text);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }

    private function backUrl(Request $request): string
    {
        $back = (string) $request->query('back', '');
        $base = route('admin.emails.index');
        if ($back !== '' && str_starts_with($back, $base)) {
            return $back;
        }

        return $base;
    }

    private function accountOrFail(): EmailAccount
    {
        $account = Schema::hasTable('email_accounts') ? EmailAccount::primary() : null;
        abort_unless($account, 404, 'No hay un buzón configurado.');

        return $account;
    }

    private function fail(Request $request, string $message, int $status)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['ok' => false, 'message' => $message], $status);
        }

        return back()->withInput()->with('error', $message);
    }
}
