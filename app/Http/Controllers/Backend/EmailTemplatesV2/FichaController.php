<?php

namespace App\Http\Controllers\Backend\EmailTemplatesV2;

use App\Http\Controllers\Controller;
use App\Mail\MarketingEmailMailable;
use App\Models\EmailTemplate;
use App\Models\Quote;
use App\Models\StoreOrder;
use App\Services\LeadMailService;
use App\Services\StoreOrderMailService;
use App\Support\EmailTemplates\Blocks;
use App\Support\EmailTemplates\Catalog;
use App\Support\EmailTemplates\Renderer;
use App\Support\EmailTemplates\Starters;
use App\Support\EmailTemplates\Usage;
use App\Support\LogisticsV2\Grid;
use App\Support\LogisticsV2\History;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Plantillas de correo v2 — ficha (Crear / Ver / Editar / Copiar): General, Diseño (bloques), Variables, Dónde se usa,
 * Prueba e Historial. Las plantillas anteriores hechas con código HTML se editan como código hasta pasarlas a bloques.
 */
class FichaController extends Controller
{
    private const LABELS = ['name' => 'el nombre', 'subject' => 'el asunto', 'purpose' => 'para qué es', 'is_active' => 'el estado', 'html_body' => 'el diseño'];

    public function __construct(private Usage $usage)
    {
    }

    public function create(Request $request)
    {
        $use = Catalog::use($request->query('uso', 'cotizacion'));
        $t = new EmailTemplate(['purpose' => $use, 'is_active' => true, 'blocks_json' => Starters::basic($use)]);
        if ($request->filled('copy') && ($src = EmailTemplate::find((int) $request->query('copy')))) {
            $t->fill($src->only(['subject', 'html_body', 'blocks_json']));
            $t->purpose = Catalog::use($src->purpose);
            $t->name = mb_substr($src->name, 0, 240) . ' (copia)';
        }

        return $this->render($t, 'crear');
    }

    public function store(Request $request): JsonResponse
    {
        $t = EmailTemplate::create($this->validated($request, null) + ['type' => 'transaccional', 'created_by' => auth()->id()]);

        return response()->json(['ok' => true, 'id' => $t->id, 'message' => 'Plantilla creada.', 'redirect' => route('admin.email-templates-v2.show', $t->id)]);
    }

    public function show(EmailTemplate $template)
    {
        return $this->render($template, 'ver');
    }

    public function edit(EmailTemplate $template)
    {
        return $this->render($template, 'editar');
    }

    public function update(Request $request, EmailTemplate $template): JsonResponse
    {
        $template->update($this->validated($request, $template));

        return response()->json(['ok' => true, 'message' => 'Plantilla guardada.', 'redirect' => route('admin.email-templates-v2.show', $template->id)]);
    }

    /** Filas HTML de los bloques que se están diseñando, en el mismo orden (con ejemplos en los bloques del sistema). */
    public function blocks(Request $request): JsonResponse
    {
        $use = Catalog::use($request->input('purpose'));
        $sample = [];
        foreach (Catalog::sampleData($use) as $k => $v) {
            $sample['{{' . $k . '}}'] = $v;
        }

        return response()->json(['rows' => array_map(fn ($b) => strtr(Blocks::one($b, $use), $sample), Blocks::clean($request->input('blocks')))]);
    }

    /** Diseño básico de un uso, o el de una plantilla existente. */
    public function starter(Request $request): JsonResponse
    {
        $src = $request->filled('from') ? EmailTemplate::find((int) $request->query('from')) : null;

        return response()->json(['blocks' => $src && $src->blocks_json ? Blocks::clean($src->blocks_json) : Starters::basic(Catalog::use($request->query('purpose'))), 'subject' => $src?->subject]);
    }

    /** GET = lo guardado; POST = lo que se está editando. Siempre con datos de ejemplo. */
    public function preview(Request $request, ?EmailTemplate $template = null): Response
    {
        $t = $template ?? new EmailTemplate();
        if ($request->isMethod('post')) {
            $t = new EmailTemplate(['subject' => (string) $request->input('subject'), 'purpose' => Catalog::use($request->input('purpose')), 'html_body' => $this->body($request)[0]]);
        }

        // En su propia pestaña el HTML de la plantilla no debe poder ejecutar nada con la sesión del panel.
        return response(Renderer::sample($t)['html'])->header('Content-Security-Policy', "sandbox; script-src 'none'");
    }

    /** Prueba a un correo, con datos de ejemplo o con el último registro real. No queda en ningún registro. */
    public function test(Request $request, EmailTemplate $template, LeadMailService $smtp, StoreOrderMailService $orders): JsonResponse
    {
        $data = $request->validate(['to' => ['required', 'email', 'max:190'], 'with' => ['nullable', Rule::in(['ej', 'ult'])]], ['to.required' => 'Escribe a qué correo se manda.', 'to.email' => 'El correo no es válido.']);
        $fail = fn (string $m) => response()->json(['message' => $m, 'errors' => ['to' => [$m]]], 422);
        if ($problem = $smtp->smtpProblem()) {
            return $fail('No se pudo enviar la prueba: ' . $problem);
        }
        $mail = null;
        if (($data['with'] ?? 'ej') === 'ult') {
            if ($template->purpose === 'cotizacion' && Grid::can('quotes', 'view') && ($q = Quote::latest('id')->first())) {
                $mail = Renderer::quote($template, $q);
            } elseif ($template->purpose === 'pedido' && Grid::can('orders', 'view') && ($o = StoreOrder::latest('id')->first())) {
                $d = $orders->viewData($o, $o->status === 'enviado' ? 'shipped' : 'created_offline', 'tpl:' . $template->id);
                $mail = isset($d['custom_html']) ? ['subject' => $d['subject'], 'html' => $d['custom_html']] : null;
            }
            if (! $mail) {
                return $fail('No hay un registro real para llenarla: elige «Datos de ejemplo».');
            }
        }
        $mail ??= Renderer::sample($template);
        try {
            Mail::to($data['to'])->send(new MarketingEmailMailable(['subject' => '[PRUEBA] ' . $mail['subject'], 'html' => $mail['html']]));
        } catch (\Throwable $e) {
            report($e);

            return $fail('No se pudo enviar la prueba: revisa el correo de salida en Integraciones.');
        }

        return response()->json(['ok' => true, 'message' => 'Correo de prueba enviado a ' . $data['to'] . '.']);
    }

    /** @return array{0:string,1:?array} HTML del correo y sus bloques (null = plantilla de código) */
    private function body(Request $request): array
    {
        if ($request->input('mode') === 'code') {
            return [(string) $request->input('html_body'), null];
        }
        $blocks = Blocks::clean(json_decode((string) $request->input('blocks_json'), true));

        return [Blocks::html($blocks, Catalog::use($request->input('purpose'))), $blocks];
    }

    private function validated(Request $request, ?EmailTemplate $t): array
    {
        $request->merge(['name' => trim((string) $request->input('name')), 'subject' => trim((string) $request->input('subject'))]);
        [$html, $blocks] = $this->body($request);
        $v = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('email_templates', 'name')->ignore($t?->id)],
            'purpose' => ['required', Rule::in(array_keys(Catalog::USES))],
            'subject' => ['required', 'string', 'max:255'],
            'html_body' => ['nullable', 'string', 'max:500000'],
        ], [
            'name.required' => 'El nombre es obligatorio.', 'name.max' => 'El nombre admite máximo 255 caracteres.', 'name.unique' => 'Ya existe una plantilla con ese nombre.',
            'purpose.*' => 'Elige para qué es la plantilla.',
            'subject.required' => 'El asunto es obligatorio.', 'subject.max' => 'El asunto admite máximo 255 caracteres.',
            'html_body.max' => 'El código es demasiado largo.',
        ]);
        $v->after(function ($v) use ($request, $html, $blocks, $t) {
            $use = Catalog::use($request->input('purpose'));
            if ($blocks === [] || ($blocks === null && trim($html) === '')) {
                $v->errors()->add('design', 'El correo está vacío: agrega al menos un bloque.');
            }
            // En las de código anteriores solo se revisa si cambian de uso: pueden traer variables de un flujo.
            $written = $request->input('subject') . ' ' . ($blocks === null && $t && $t->purpose === $use ? '' : preg_replace('/<!--.*?-->/s', '', $html));
            if ($bad = Catalog::unknown($written, $use)) {
                $v->errors()->add('purpose', 'Hay variables que no sirven en «' . Catalog::USES[$use][0] . '»: {{' . implode('}}, {{', array_slice($bad, 0, 3)) . '}}');
            }
            foreach ($blocks ?? [] as $i => $b) {
                $urls = $b['tipo'] === 'boton' ? ['url'] : [];
                foreach (['url', 'img', 'facebook', 'instagram', 'linkedin'] as $k) {
                    if (($b['props'][$k] ?? '') !== '') {
                        $urls[] = $k;
                    }
                }
                foreach (array_unique($urls) as $k) {
                    if (! Blocks::safeUrl($b['props'][$k])) {
                        $v->errors()->add('design', 'Bloque ' . ($i + 1) . ' (' . Blocks::types()[$b['tipo']][0] . '): el enlace debe empezar con https:// o ser una variable.');
                        break 2;
                    }
                }
            }
            if ($t && ! $request->boolean('is_active') && $t->is_active && ($why = ListController::busy($t, $this->usage))) {
                $v->errors()->add('is_active', 'No se puede desactivar: ' . $why . '.');
            }
            if ($t && $request->input('purpose') !== $t->purpose && ($why = ListController::busy($t, $this->usage))) {
                $v->errors()->add('purpose', 'No se puede cambiar para qué es: ' . $why . '.');
            }
        });
        $data = $v->validate();
        $hasData = $blocks && array_filter($blocks, fn ($b) => str_starts_with($b['tipo'], 'd_'));

        return [
            'name' => $data['name'], 'subject' => $data['subject'], 'purpose' => $data['purpose'], 'is_active' => $request->boolean('is_active'),
            'html_body' => $html, 'blocks_json' => $blocks,
            // El armador anterior no conoce los bloques «Datos del sistema»: esas las abre como código y no los pierde.
            'builder_mode' => $blocks && ! $hasData ? 'blocks' : 'code',
        ];
    }

    private function render(EmailTemplate $t, string $mode)
    {
        abort_unless(EmailTemplate::ready(), 503, 'Falta aplicar la migración de Plantillas de correo.');
        $create = $mode === 'crear';
        $ro = $mode === 'ver';
        $use = Catalog::use($t->purpose);
        $index = route('admin.email-templates-v2.index');
        $base = $create ? null : route('admin.email-templates-v2.show', $t->id);
        $sends = $create ? [] : $this->usage->of($t);
        $est = ListController::STATES[ListController::state($t, $sends)];
        $canEdit = Grid::can('email-marketing', 'edit');
        $blocks = Blocks::clean($t->blocks_json);
        $code = ! $blocks && filled($t->html_body);
        $preview = ['id' => 'mail-preview', 'label' => 'Vista previa', 'icon' => 'preview', 'group' => 2, 'tooltip' => 'Ver el correo con datos de ejemplo'];

        $actions = $ro ? [
            ['id' => 'create', 'label' => 'Nueva plantilla', 'icon' => 'create', 'group' => 0, 'href' => route('admin.email-templates-v2.create'), 'permission' => ['email-marketing', 'create'], 'tooltip' => 'Nueva plantilla'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['email-marketing', 'edit'], 'tooltip' => 'Editar la plantilla'],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'href' => route('admin.email-templates-v2.create', ['copy' => $t->id]), 'permission' => ['email-marketing', 'create'], 'tooltip' => 'Nueva plantilla a partir de esta'],
            $preview,
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['email-marketing', 'delete'], 'enabled' => ! $t->is_system, 'tooltip' => $t->is_system ? 'Plantilla del sistema: no se puede eliminar' : 'Eliminar (no si algún envío la usa)'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
        ] : [
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 2, 'shortcut' => 'Ctrl+Z', 'tooltip' => 'Deshacer el último cambio del diseño'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 2, 'shortcut' => 'Ctrl+Y', 'tooltip' => 'Rehacer'],
            $preview,
        ];

        $tabs = [['key' => 'general', 'label' => 'General'], ['key' => 'design', 'label' => 'Diseño'], ['key' => 'vars', 'label' => 'Variables', 'count' => count(Catalog::vars($use))]];
        $history = $create ? [] : History::timeline('email_template', $t->id, self::LABELS, 'la plantilla');
        if (! $create) {
            $tabs[] = ['key' => 'uso', 'label' => 'Dónde se usa', 'count' => count($sends)];
        }
        if ($ro && $canEdit) {
            $tabs[] = ['key' => 'prueba', 'label' => 'Prueba'];
        }
        if (! $create) {
            $tabs[] = ['key' => 'historial', 'label' => 'Historial', 'count' => count($history)];
        }

        $uses = [];
        foreach (Catalog::USES as $k => $u) {
            $uses[$k] = ['name' => $u[0], 'vars' => Catalog::vars($k), 'palette' => Blocks::palette($k)];
        }

        return view('admin.logistics-v2.ficha', ['f' => [
            'mode' => $mode, 'section' => 'Comunicación', 'title' => $create ? 'Nueva plantilla' : $t->name, 'crumb' => 'Plantillas de correo',
            'indexUrl' => $index, 'classic' => route('admin.email-marketing.index'), 'actions' => $actions, 'pageKey' => $create ? null : 'email-templates-v2-ficha', 'tabs' => $tabs,
            'head' => [
                'tint' => '#fff4ec', 'tileColor' => '#c2410c', 'svg' => 'M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM22 7l-10 6L2 7',
                'eyebrow' => 'PLANTILLA DE CORREO', 'name' => $t->name ?: 'Nueva plantilla', 'status' => $create ? ['Nueva', 'neu'] : $est,
                'idLabel' => 'Para qué es', 'id' => Catalog::USES[$use][0],
                'keys' => [['Asunto', Renderer::text((string) $t->subject, Catalog::sample($use)) ?: '—'], ['Actualizada', SapDate::d($t->updated_at, 'hoy')]],
                'chips' => [['BLOQUES', $code ? 'Código' : (string) count($blocks)], ['ENVÍOS', (string) count($sends)]],
            ],
            'panels' => 'admin.email-templates-v2.panels',
            'data' => [
                't' => $t, 'ro' => $ro, 'create' => $create, 'canEdit' => $canEdit, 'use' => $use, 'sends' => $sends, 'history' => $history, 'code' => $code,
                'uses' => array_map(fn ($u) => $u[0], Catalog::USES), 'text' => $t->subject . ' ' . ($code ? $t->html_body : json_encode($blocks, JSON_UNESCAPED_UNICODE)),
                'bases' => $create ? EmailTemplate::whereNotNull('blocks_json')->orderBy('name')->get(['id', 'name', 'purpose']) : collect(),
                'by' => $t->creator ? Grid::userName($t->creator) : 'Sistema',
            ],
            'config' => [
                'mode' => $mode, 'id' => $t->id, 'label' => $t->name ?: 'Nueva plantilla', 'noun' => ['one' => 'plantilla', 'many' => 'plantillas'],
                'saveUrl' => $create ? route('admin.email-templates-v2.store') : route('admin.email-templates-v2.update', $t->id), 'method' => $create ? 'POST' : 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base ? $base . '/editar' : null,
                'deps' => route('admin.email-templates-v2.dependencies'), 'destroy' => route('admin.email-templates-v2.destroy'),
                'tabLabels' => ['general' => 'General', 'design' => 'Diseño'],
                'tpl' => [
                    'use' => $use, 'uses' => $uses, 'blocks' => $blocks, 'code' => $code, 'types' => Blocks::types(),
                    'blocksUrl' => route('admin.email-templates-v2.blocks'), 'starterUrl' => route('admin.email-templates-v2.starter'),
                    'previewUrl' => $ro ? route('admin.email-templates-v2.preview', $t->id) : route('admin.email-templates-v2.preview-draft'),
                    'testUrl' => $create ? null : route('admin.email-templates-v2.test', $t->id),
                ],
            ],
        ]]);
    }
}
