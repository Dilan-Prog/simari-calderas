<?php

namespace App\Http\Controllers\Backend\LeadsV2;

use App\Http\Controllers\Backend\Crm\LeadDealController;
use App\Http\Controllers\Backend\Crm\LeadInboxController;
use App\Http\Controllers\Backend\Crm\LeadStageController;
use App\Http\Controllers\Backend\Crm\LeadTaskController;
use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\Task;
use App\Support\SapAudiencesUi;
use App\Support\SapFunnelUi;
use App\Support\SapLeadsUi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inbox de correo / Inbox de entrada v2 (vista a la medida, InboxCorreo-vista / InboxEntrada-vista).
 *
 * Una sola vista para las dos bandejas ({box} = entrada|correo). Los datos salen de InboxDataController
 * (que a su vez usa LeadInboxController::index de la bandeja clásica). Las acciones NO tienen lógica propia:
 * cada una llama al mismo método del controlador clásico (admin.leads-inbox.*, misma validación y servicios)
 * y convierte su redirección con aviso («success» / «error») en JSON para que la página no se recargue.
 *
 * ?lead=ID preselecciona el lead; ?embed=1 quita barras y ruta (la Ficha del lead del Embudo la incrusta).
 */
class InboxController extends Controller
{
    public function index(Request $request, string $box)
    {
        // Lead de la otra bandeja (p. ej. un aviso o el Embudo con un lead de correo): a su bandeja.
        if ($request->filled('lead') && ctype_digit((string) $request->query('lead'))) {
            $source = Lead::whereKey((int) $request->query('lead'))->value('source');
            $own = $source !== null ? Lead::inboxOf($source) : $box;
            if ($own !== $box && SapLeadsUi::inboxEnabled($own)) {
                return redirect()->route('admin.leads-v2.inbox', ['box' => $own] + $request->query());
            }
        }

        $embed = $request->boolean('embed');
        $payload = app(InboxDataController::class)->payload($request, $box);
        $user = $request->user();
        $title = $box === Lead::INBOX_CORREO ? 'Inbox de correo' : 'Inbox de entrada';

        return view('admin.leads-v2.inbox.index', [
            'box'     => $box,
            'title'   => $title,
            'embed'   => $embed,
            'payload' => $payload,
            'config'  => $this->config($box, $embed, $user),
            // «Agregar a audiencia…» (ui.sap_inbox_audience): null = apagado, ni botón, ni chip «Seleccionar», ni diálogo.
            'audience' => $this->audience($box, $user),
        ]);
    }

    /** URLs de «Agregar a audiencia…» (leads-inbox-audience.js); null si el interruptor está apagado para este usuario. */
    private function audience(string $box, $user): ?array
    {
        if (! SapAudiencesUi::inboxAddEnabled($user) || ! Route::has('admin.leads-v2.audiences.options')) {
            return null;
        }

        return [
            'box'     => $box,
            'inbox'   => $box === Lead::INBOX_CORREO ? 'Inbox de correo' : 'Inbox de entrada',
            'options' => route('admin.leads-v2.audiences.options'),
            'lead'    => route('admin.leads-v2.audiences.lead', ['lead' => 0]),
            'add'     => route('admin.leads-v2.audiences.add'),
            'create'  => (bool) $user?->hasPermission('audiences', 'create'),
        ];
    }

    /** URLs y permisos que lee leads-inbox.js. «__ID__» se reemplaza por el id del lead. */
    private function config(string $box, bool $embed, $user): array
    {
        $id = '__ID__';
        $can = fn (string $m, string $a = 'view') => (bool) $user?->hasPermission($m, $a);
        $leadsOn = SapLeadsUi::enabled($user);
        $r = fn (string $name, array $p = []) => Route::has($name) ? route($name, $p) : null;
        $v2 = fn (string $name, array $p = []) => $leadsOn && Route::has($name) ? route($name, $p) : null;
        $other = $box === Lead::INBOX_CORREO ? Lead::INBOX_ENTRADA : Lead::INBOX_CORREO;

        $funnel = SapFunnelUi::enabled($user) && Route::has('admin.funnel-v2.index')
            ? route('admin.funnel-v2.index')
            : $r('admin.whatsapp-funnel.index');

        return [
            'box'   => $box,
            'embed' => $embed,
            'user'  => ['id' => $user?->id, 'name' => $user ? trim($user->first_name . ' ' . $user->last_name) : ''],
            'can'   => [
                'create'  => $can('leads-inbox', 'create'),
                'edit'    => $can('leads-inbox', 'edit'),
                'deals'   => $can('deals', 'create'),
                'dealsEdit' => $can('deals', 'edit'),
                'clients' => $can('clients', 'create'),
                'delete'  => $can('leads-inbox', 'edit') && view()->exists('admin.leads-v2.partials.delete-dialog') && Route::has('admin.leads-v2.delete.apply'),
            ],
            'urls' => [
                'data'     => route('admin.leads-v2.inbox.data', ['box' => $box]),
                'self'     => route('admin.leads-v2.inbox', ['box' => $box]),
                'inboxes'  => [
                    $box   => route('admin.leads-v2.inbox', ['box' => $box]),
                    $other => SapLeadsUi::inboxEnabled($other) ? route('admin.leads-v2.inbox', ['box' => $other]) : route('admin.leads-inbox.index', ['inbox' => $other]),
                ],
                'live'     => $r('admin.leads-inbox.live'),
                'funnel'   => $funnel,
                'replies'  => SapLeadsUi::repliesEnabled($user) && Route::has('admin.leads-v2.quick-replies.index')
                    ? route('admin.leads-v2.quick-replies.index') : $r('admin.leads-inbox.quick-replies.index'),
                // Ficha completa / editar / crear: la v2 (LIST) si está encendida; si no, la clásica.
                'show'     => $v2('admin.leads-v2.show', ['lead' => $id, 'inbox' => $box]) ?? $r('admin.leads-inbox.show', ['lead' => $id]),
                'edit'     => $v2('admin.leads-v2.edit', ['lead' => $id, 'inbox' => $box]),
                'create'   => $v2('admin.leads-v2.create', ['inbox' => $box]),
                'classic'  => route('admin.leads-inbox.index', ['inbox' => $box]),
                'store'    => route('admin.leads-v2.inbox.store', ['box' => $box]),
                'act'      => collect(['assign', 'close', 'reopen', 'note', 'contact', 'whatsapp', 'email', 'stage', 'task', 'deal'])
                    ->mapWithKeys(fn ($a) => [$a => route('admin.leads-v2.inbox.' . $a, ['box' => $box, 'lead' => $id])])->all(),
                'tagsAdd'  => route('admin.leads-inbox.tags.attach', ['lead' => $id]),
                'tagsF4'   => $v2('admin.leads-v2.f4', ['entity' => 'tags']),
                'tagsDel'  => route('admin.leads-inbox.tags.detach', ['lead' => $id, 'tag' => '__TAG__']),
                'customer' => $r('admin.leads-inbox.customer.store', ['lead' => $id]),
                'waTpl'    => route('admin.leads-inbox.whatsapp.templates', ['lead' => $id]),
                'mailTpl'  => route('admin.leads-inbox.email.template', ['lead' => $id, 'template' => '__TPL__']),
                'unlink'   => route('admin.leads-v2.inbox.unlink', ['box' => $box, 'lead' => $id, 'deal' => '__DEAL__', 'quote' => '__QUOTE__']),
            ],
        ];
    }

    // ── Acciones (mismos métodos de la bandeja clásica, respuesta JSON) ─────────────────────────

    public function store(Request $request, string $box): JsonResponse
    {
        $res = $this->relay($request, [app(LeadInboxController::class), 'store'], []);
        $data = $res->getData(true);
        if (($data['ok'] ?? false) && ! empty($data['target']) && preg_match('#/leads/(\d+)(?:[/?]|$)#', (string) parse_url($data['target'], PHP_URL_PATH), $m)) {
            $lead = Lead::find((int) $m[1]);
            if ($lead) {
                $data['lead'] = $lead->id;
                $data['box'] = Lead::inboxOf($lead->source);
                unset($data['target']);
            }
        }

        return response()->json($data, $res->getStatusCode());
    }

    public function assign(Request $request, string $box, Lead $lead): JsonResponse
    {
        return $this->relay($request, [app(LeadInboxController::class), 'assign'], ['lead' => $lead]);
    }

    public function close(Request $request, string $box, Lead $lead): JsonResponse
    {
        return $this->relay($request, [app(LeadInboxController::class), 'closeConversation'], ['lead' => $lead]);
    }

    public function reopen(Request $request, string $box, Lead $lead): JsonResponse
    {
        return $this->relay($request, [app(LeadInboxController::class), 'reopenConversation'], ['lead' => $lead]);
    }

    public function note(Request $request, string $box, Lead $lead): JsonResponse
    {
        return $this->relay($request, [app(LeadInboxController::class), 'storeNote'], ['lead' => $lead]);
    }

    public function contact(Request $request, string $box, Lead $lead): JsonResponse
    {
        return $this->relay($request, [app(LeadInboxController::class), 'updateContact'], ['lead' => $lead]);
    }

    public function whatsapp(Request $request, string $box, Lead $lead): JsonResponse
    {
        return $this->relay($request, [app(LeadInboxController::class), 'sendWhatsapp'], ['lead' => $lead]);
    }

    public function email(Request $request, string $box, Lead $lead): JsonResponse
    {
        return $this->relay($request, [app(LeadInboxController::class), 'sendEmail'], ['lead' => $lead]);
    }

    public function stage(Request $request, string $box, Lead $lead): JsonResponse
    {
        return $this->relay($request, [app(LeadStageController::class), 'update'], ['lead' => $lead]);
    }

    public function task(Request $request, string $box, Lead $lead): JsonResponse
    {
        // «Estado» del diálogo del diseño (Abierto / Pendiente / En Proceso). La acción clásica siempre crea
        // la tarea «Abierto»; si se eligió otro estado se aplica a la tarea recién creada.
        $status = $request->validate(['status' => 'nullable|in:open,pending,in_progress'])['status'] ?? 'open';
        $before = (int) Task::where('taskable_type', Lead::class)->where('taskable_id', $lead->id)->max('id');

        $response = $this->relay($request, [app(LeadTaskController::class), 'store'], ['lead' => $lead]);

        if ($status !== 'open' && $response->getStatusCode() < 300) {
            Task::where('taskable_type', Lead::class)->where('taskable_id', $lead->id)
                ->where('id', '>', $before)->where('status', 'open')
                ->get()->each(fn (Task $t) => $t->update(['status' => $status]));
        }

        return $response;
    }

    public function deal(Request $request, string $box, Lead $lead): JsonResponse
    {
        return $this->relay($request, [app(LeadDealController::class), 'store'], ['lead' => $lead]);
    }

    public function unlink(Request $request, string $box, Lead $lead, Deal $deal, Quote $quote): JsonResponse
    {
        return $this->relay($request, [app(LeadDealController::class), 'unlinkQuote'], ['lead' => $lead, 'deal' => $deal, 'quote' => $quote]);
    }

    /**
     * Ejecuta la acción clásica y traduce su respuesta: JSON tal cual; redirección → {ok, message} con el aviso
     * que dejó en la sesión (que se borra para que no aparezca después en otra pantalla). Las validaciones
     * fallidas ya responden 422 en JSON porque la petición pide Accept: application/json.
     */
    private function relay(Request $request, array $target, array $params): JsonResponse
    {
        $request->headers->set('Accept', 'application/json');
        $session = $request->hasSession() ? $request->session() : null;

        /** @var Response $response */
        $response = app()->call($target, $params);
        if ($response instanceof JsonResponse) {
            return $response;
        }

        $error = $session?->get('error');
        $success = $session?->get('success');
        $bag = $session?->get('errors');
        $first = $bag instanceof ViewErrorBag ? $bag->first() : null;
        $session?->forget(['error', 'success', 'errors', 'composer_tab', '_old_input']);

        if ($error || $first) {
            return response()->json(['ok' => false, 'message' => $error ?: $first], 422);
        }

        // Las acciones relevadas regresan a la bandeja clásica; solo «store» usa el destino (la ficha del lead nuevo).
        return response()->json([
            'ok'       => true,
            'message'  => $success ?: 'Listo.',
            'target'   => $response instanceof RedirectResponse ? $response->getTargetUrl() : null,
        ]);
    }
}
