<?php

namespace App\Http\Controllers\Backend\LeadsV2;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadQuickReply;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Respuestas rápidas v2 — Ficha Ver / Crear / Editar (VentasCRM-leads-inbox--respuestas-rapidas.dc.html,
 * pantallas ficha, crear y editar). Pestañas del diseño: Respuesta («Botón y mensaje» + «Dónde aparece»),
 * Variables («Variables disponibles» + «Así se vería» con un lead real) e Historial (propuesta: el modelo no
 * registra quién crea, edita o borra; se muestran solo las fechas de created_at / updated_at).
 * Guardar responde JSON; mismas reglas que LeadQuickReplyController (pantalla clásica) con los textos del diseño.
 */
class QuickReplyFichaController extends Controller
{
    public const TABS = [
        'respuesta' => ['Respuesta', 'msg'],
        'variables' => ['Variables', 'info'],
        'historial' => ['Historial', 'history'],
    ];

    public function create(Request $request)
    {
        abort_unless(LeadQuickReply::supported(), 404);
        // Valores por omisión del diseño (M.form(null)): WhatsApp API y QR encendidos, Correo apagado, activa.
        $reply = new LeadQuickReply(['name' => '', 'body' => '', 'channels' => ['wa_api', 'wa_qr'], 'sort_order' => null, 'is_active' => true]);
        $note = null;
        if ($request->filled('copiar') && ($src = LeadQuickReply::find((int) $request->query('copiar')))) {
            // M.copy del diseño: «… (copia)» con el nombre recortado a 52 y el orden vacío (al final).
            $reply->name = mb_substr((string) $src->name, 0, 52) . ' (copia)';
            $reply->body = $src->body;
            $reply->channels = QuickReplyListController::channels($src);
            $reply->is_active = $src->is_active;
            $note = 'Copia de «' . $src->name . '»: revisa el texto del botón y guarda. El orden queda al final.';
        }

        return $this->page($reply, 'crear', $note, $request);
    }

    public function show(Request $request, LeadQuickReply $reply)
    {
        return $this->page($reply, 'ver', null, $request);
    }

    public function edit(Request $request, LeadQuickReply $reply)
    {
        return $this->page($reply, 'editar', null, $request);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(LeadQuickReply::supported(), 404);
        $data = $this->validated($request);
        $data['sort_order'] ??= ((int) LeadQuickReply::max('sort_order')) + 10;
        $reply = LeadQuickReply::create($data);

        return response()->json([
            'ok' => true, 'id' => $reply->id, 'name' => $reply->name,
            'url' => QuickReplyListController::showUrl($reply->id),
            'edit_url' => QuickReplyListController::showUrl($reply->id) . '/editar',
            'message' => 'Se creó la respuesta rápida «' . $reply->name . '»',
        ]);
    }

    public function update(Request $request, LeadQuickReply $reply): JsonResponse
    {
        $data = $this->validated($request);
        $data['sort_order'] ??= $reply->sort_order;
        $reply->update($data);

        return response()->json([
            'ok' => true, 'id' => $reply->id, 'name' => $reply->name,
            'url' => QuickReplyListController::showUrl($reply->id),
            'updated_at' => $reply->updated_at?->toIso8601String(),
            'message' => 'Se guardó la respuesta rápida «' . $reply->name . '»',
        ]);
    }

    /** Mismas reglas que la pantalla clásica (LeadQuickReplyController::validated) con los mensajes del diseño. */
    private function validated(Request $request): array
    {
        $v = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:60'],
            'body' => ['required', 'string', 'max:4000'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['string', Rule::in(array_keys(LeadQuickReply::CHANNELS))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'El texto del botón es obligatorio.',
            'name.max' => 'El texto del botón admite hasta 60 caracteres.',
            'body.required' => 'El mensaje es obligatorio.',
            'body.max' => 'El mensaje admite hasta 4000 caracteres.',
            'channels.required' => 'Elige al menos un canal donde estará activa.',
            'channels.min' => 'Elige al menos un canal donde estará activa.',
            'channels.*.in' => 'Canal no válido: usa WhatsApp API, WhatsApp QR o Correo.',
            'sort_order.integer' => 'El orden debe ser un número entero de 0 o más.',
            'sort_order.min' => 'El orden debe ser un número entero de 0 o más.',
            'sort_order.max' => 'El orden admite hasta 100000.',
        ]);
        $data = $v->validate();

        return [
            'name' => trim($data['name']),
            'body' => trim($data['body']),
            'channels' => array_values(array_unique($data['channels'])),
            'sort_order' => isset($data['sort_order']) && $data['sort_order'] !== '' ? (int) $data['sort_order'] : null,
            'is_active' => $request->boolean('is_active'),
        ];
    }

    // ── Página ────────────────────────────────────────────────────────────────

    private function page(LeadQuickReply $reply, string $mode, ?string $note, Request $request)
    {
        $activeTab = (string) $request->query('tab', 'respuesta');
        if (! isset(self::TABS[$activeTab])) {
            $activeTab = 'respuesta';
        }
        [$example, $vars] = self::example();

        return view('admin.leads-v2.quick-replies.ficha.show', [
            'reply' => $reply,
            'mode' => $mode,
            'tabs' => self::TABS,
            'activeTab' => $activeTab,
            'note' => $note,
            'channels' => QuickReplyListController::channels($reply),
            'example' => $example,
            'exampleVars' => $vars,
            'history' => $reply->exists ? self::history($reply) : [],
            'canEdit' => QuickReplyListController::can('edit'),
        ]);
    }

    /**
     * «Así se vería»: el lead más reciente con nombre (dato real) y los valores que tomarían las variables con
     * LeadQuickReply::fillVars. Sin leads: null y los textos por omisión del modelo («buen día», «tu empresa»…).
     *
     * @return array{0: ?array, 1: array<string, string>}
     */
    public static function example(): array
    {
        $lead = Lead::query()->whereNotNull('contact_name')->where('contact_name', '!=', '')->latest('id')->first();
        $vars = [];
        foreach (['{nombre}', '{primer_nombre}', '{empresa}', '{negocio}'] as $token) {
            $vars[$token] = LeadQuickReply::fillVars($token, $lead);
        }
        if (! $lead) {
            return [null, $vars];
        }
        $deals = LeadQuickReply::openDeals($lead);
        $company = trim((string) ($lead->contact_company ?: optional($lead->customer)->company));
        $sub = array_filter([
            $company,
            $deals ? (count($deals) === 1 ? 'negocio ' . $deals[0] : count($deals) . ' negocios abiertos (se elige al insertar)') : 'sin negocio abierto',
        ]);

        return [['title' => 'Lead: ' . trim((string) $lead->contact_name), 'sub' => implode(' · ', $sub), 'chip' => 'Ejemplo'], $vars];
    }

    /** Historial (propuesta): solo fechas reales; quién lo hizo no se registra hoy («—»). */
    public static function history(LeadQuickReply $reply): array
    {
        $out = [];
        if ($reply->updated_at && $reply->created_at && $reply->updated_at->gt($reply->created_at)) {
            $out[] = ['when' => QuickReplyListController::dateLabel($reply->updated_at) . ' · ' . $reply->updated_at->format('H:i'), 'who' => '—', 'what' => 'Última edición'];
        }
        if ($reply->created_at) {
            $out[] = ['when' => QuickReplyListController::dateLabel($reply->created_at) . ' · ' . $reply->created_at->format('H:i'), 'who' => '—', 'what' => 'Creada'];
        }

        return $out;
    }
}
