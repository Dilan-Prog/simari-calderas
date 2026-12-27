<?php

namespace App\Http\Controllers\Backend\OrderEmailsV2;

use App\Http\Controllers\Controller;
use App\Models\EmailTemplate;
use App\Models\StoreOrderEmail;
use App\Services\LeadMailService;
use App\Services\StoreOrderMailService;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Correos de pedidos v2 — Ficha (Ver / Editar) de un correo: Contenido, Ajustes generales (iguales para los seis),
 * Registro de envíos y Prueba. El aviso interno no se redacta: solo se enciende y se elige a quién llega.
 */
class FichaController extends Controller
{
    public function __construct(private EventCatalog $events, private StoreOrderMailService $mail, private LeadMailService $smtp)
    {
    }

    public function show(int $event)
    {
        return $this->render(EventCatalog::key($event), 'ver');
    }

    public function edit(int $event)
    {
        return $this->render(EventCatalog::key($event), 'editar');
    }

    public function update(Request $request, int $event): JsonResponse
    {
        $key = EventCatalog::key($event);
        $staff = EventCatalog::isStaff($key);
        $custom = $staff ? null : $this->mail->customTemplate($key, (string) $request->input('template'));
        // Una plantilla sin título o sin texto no pide ese dato.
        $has = $custom ? $this->mail->templateTexts($custom) : ['heading' => '', 'intro' => ''];
        $v = Validator::make($request->all(), [
            'copy_to' => ['nullable', 'string', 'max:500'],
            'footer' => ['nullable', 'string', 'max:2000'],
            'staff_to' => ['nullable', 'string', 'max:500'],
        ] + ($staff ? [] : [
            'subject' => ['required', 'string', 'max:200'],
            'heading' => [$has['heading'] === null ? 'nullable' : 'required', 'string', 'max:150'],
            'intro' => [$has['intro'] === null ? 'nullable' : 'required', 'string', 'max:3000'],
            'template' => ['required', Rule::in(array_keys($this->mail->templateOptions()))],
        ]), [
            'subject.required' => 'El asunto es obligatorio.',
            'subject.max' => 'El asunto admite máximo 200 caracteres.',
            'heading.required' => 'El título es obligatorio.',
            'heading.max' => 'El título admite máximo 150 caracteres.',
            'intro.required' => 'El mensaje es obligatorio.',
            'intro.max' => 'El mensaje admite máximo 3000 caracteres.',
            'template.*' => 'Elige una plantilla de la lista.',
            'footer.max' => 'El pie admite máximo 2000 caracteres.',
            'copy_to.max' => 'La copia admite máximo 500 caracteres.',
            'staff_to.max' => 'Los destinos admiten máximo 500 caracteres.',
        ]);
        $v->after(function ($v) use ($request) {
            try {
                $this->smtp->parseCc((string) $request->input('copy_to'));
            } catch (RuntimeException $e) {
                $v->errors()->add('copy_to', $e->getMessage());
            }
            foreach (preg_split('/[,;\s]+/', (string) $request->input('staff_to'), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $m) {
                if (! filter_var($m, FILTER_VALIDATE_EMAIL)) {
                    $v->errors()->add('staff_to', 'El correo «' . $m . '» no es válido.');
                    break;
                }
            }
        });
        $data = $v->validate();

        DB::transaction(function () use ($request, $data, $key, $staff, $custom) {
            $uid = auth()->id();
            // Vacío en «Destinos» = vuelve al correo por defecto de config/order_emails.php.
            foreach (['copy_to', 'footer', 'staff_to'] as $k) {
                $this->mail->saveSetting($k, trim((string) ($data[$k] ?? '')), 'string', $uid);
            }
            $this->mail->saveSetting('enabled', $request->boolean('all_enabled'), 'boolean', $uid);
            $this->mail->saveSetting($staff ? 'staff_enabled' : "$key.enabled", $request->boolean('event_enabled'), 'boolean', $uid);
            if ($staff) {
                return;
            }
            $this->mail->saveSetting("$key.template", $data['template'], 'string', $uid);
            // Con plantilla se guarda solo lo que se cambió aquí: si la plantilla se edita, lo demás la sigue.
            foreach ($custom ? $this->mail->templateTexts($custom) : ['subject' => '', 'heading' => '', 'intro' => ''] as $k => $own) {
                $text = trim(str_replace("\r\n", "\n", (string) ($data[$k] ?? '')));
                if ($custom) {
                    $this->mail->saveSetting("$key.tpl_$k", $text === trim((string) $own) ? '' : $text, 'string', $uid);
                } else {
                    $this->mail->saveSetting("$key.$k", $text, 'string', $uid);
                }
            }
        });

        return response()->json(['ok' => true, 'message' => 'Correo guardado.', 'redirect' => route('admin.order-emails-v2.show', $event)]);
    }

    /** HTML con un pedido de ejemplo. GET = lo guardado; POST = los textos que se están editando. */
    public function preview(Request $request, int $event): Response|JsonResponse
    {
        $key = EventCatalog::key($event);
        if (EventCatalog::isStaff($key)) {
            return response(view('emails.store-order-staff', $this->mail->staffViewData($this->mail->sampleOrder()))->render());
        }
        $draft = $request->isMethod('post') ? array_filter($request->only(['subject', 'heading', 'intro']), 'is_string') : [];
        $template = $request->input('template');

        $data = $this->mail->viewData($this->mail->sampleOrder($key), $key, is_string($template) ? $template : null, $draft);
        $html = $this->mail->html($data);

        return $request->expectsJson() ? response()->json(['subject' => $data['subject'], 'html' => $html]) : response($html);
    }

    /** Correo de prueba con lo guardado y un pedido de ejemplo; no queda en el registro. */
    public function test(Request $request, int $event): JsonResponse
    {
        $key = EventCatalog::key($event);
        $data = $request->validate(['to' => ['required', 'email', 'max:190']], ['to.required' => 'Escribe a qué correo se manda.', 'to.email' => 'El correo no es válido.']);
        try {
            $this->mail->sendSample($key, $data['to']);
        } catch (\Throwable $e) {
            if (! $e instanceof RuntimeException) {
                report($e);
            }
            $msg = 'No se pudo enviar la prueba: ' . $e->getMessage();

            return response()->json(['message' => $msg, 'errors' => ['to' => [$msg]]], 422);
        }

        return response()->json(['ok' => true, 'message' => 'Correo de prueba enviado a ' . $data['to'] . '.']);
    }

    /** Vuelve a mandar un correo del registro con el texto actual. */
    public function resend(StoreOrderEmail $email): JsonResponse
    {
        abort_if($email->storeOrder === null, 404);
        $log = $this->mail->send($email->storeOrder, $email->event, auth()->id());
        if ($log->status !== StoreOrderEmail::STATUS_SENT) {
            return response()->json(['message' => 'No se pudo reenviar: ' . $log->error], 422);
        }

        return response()->json(['ok' => true, 'message' => 'Correo reenviado a ' . $log->to_email . '.']);
    }

    /** Textos de cada opción de «Plantilla», para llenarlos al elegirla. «base» = los guardados de los diseños de siempre. */
    private function texts(string $key): array
    {
        return ['base' => $this->mail->designTexts($key)]
            + EmailTemplate::available('pedido')->get()->mapWithKeys(fn ($t) => ['tpl:' . $t->id => $this->mail->templateTexts($t)])->all();
    }

    private function render(string $key, string $mode)
    {
        $e = $this->events->find($key);
        $ro = $mode === 'ver';
        $index = route('admin.order-emails-v2.index');
        $base = route('admin.order-emails-v2.show', $e['id']);
        $canEdit = Grid::can('orders', 'edit');
        [$ok, $bad, $last] = EventCatalog::counts()[$key] ?? [0, 0, null];
        $sender = $this->smtp->sender();
        $problem = $this->smtp->smtpProblem();
        $preview = ['id' => 'mail-preview', 'label' => 'Vista previa', 'icon' => 'preview', 'group' => 2, 'tooltip' => 'Ver el correo con un pedido de ejemplo'];
        $actions = $ro ? [
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['orders', 'edit'], 'tooltip' => 'Editar el correo'],
            $preview,
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
        ] : [
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            $preview,
        ];
        $logs = StoreOrderEmail::with(['storeOrder:id,order_number', 'sentBy'])->where('event', $key)->latest('id')->limit(40)->get();
        $tabs = [['key' => 'contenido', 'label' => 'Contenido'], ['key' => 'ajustes', 'label' => 'Ajustes generales'], ['key' => 'registro', 'label' => 'Registro de envíos', 'count' => $logs->count()]];
        if ($ro && $canEdit) {
            $tabs[] = ['key' => 'prueba', 'label' => 'Prueba'];
        }

        return view('admin.logistics-v2.ficha', ['f' => [
            'mode' => $mode,
            'section' => 'Ecommerce',
            'title' => $e['label'],
            'crumb' => 'Correos de pedidos',
            'indexUrl' => $index,
            'classic' => route('admin.order-emails.index'),
            'actions' => $actions,
            'pageKey' => 'order-emails-v2-ficha',
            'tabs' => $tabs,
            'head' => [
                'tint' => '#fff4ec', 'tileColor' => '#c2410c', 'svg' => 'M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM22 7l-10 6L2 7',
                'eyebrow' => $e['staff'] ? 'CORREO AL EQUIPO' : 'CORREO AL CLIENTE',
                'name' => $e['label'], 'status' => $this->events->state($e), 'idLabel' => 'Clave', 'id' => $key,
                'keys' => [['Plantilla', $e['template_name']], ['Último envío', SapDate::dt($last, 'Ninguno')]],
                'chips' => [['ENVIADOS', (string) $ok], ['FALLIDOS', (string) $bad, $bad ? '#b91c1c' : '#17191c']],
            ],
            'band' => $problem ? ['Los correos no están saliendo.', $problem]
                : ($e['enabled'] && ! $this->events->live($e) ? ['En pausa.', 'Este correo está encendido, pero «Correos al cliente» está apagado en Ajustes generales.'] : null),
            'panels' => 'admin.order-emails-v2.panels',
            'data' => [
                'e' => $e, 'ro' => $ro, 'canEdit' => $canEdit, 'logs' => $logs, 'sender' => $sender,
                'allEnabled' => $this->mail->enabled(), 'copyTo' => $this->mail->copyTo(), 'footer' => $this->mail->footer(), 'staffTo' => $this->mail->staffTo(),
                'templates' => $e['staff'] ? [] : $this->mail->templateOptions(), 'tokens' => (array) config('order_emails.tokens'),
                'manage' => EmailTemplate::ready() && Grid::can('email-marketing', 'view'),
            ],
            'config' => [
                'mode' => $mode, 'id' => $e['id'], 'label' => $e['label'], 'noun' => ['one' => 'correo', 'many' => 'correos'],
                'saveUrl' => route('admin.order-emails-v2.update', $e['id']), 'method' => 'PUT', 'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base . '/editar',
                'previewUrl' => route('admin.order-emails-v2.preview', $e['id']), 'testUrl' => route('admin.order-emails-v2.test', $e['id']),
                'staff' => $e['staff'], 'texts' => $e['staff'] ? [] : $this->texts($key),
                'tabLabels' => ['contenido' => 'Contenido', 'ajustes' => 'Ajustes generales'],
            ],
        ]]);
    }
}
