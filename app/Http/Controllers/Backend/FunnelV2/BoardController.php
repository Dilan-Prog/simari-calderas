<?php

namespace App\Http\Controllers\Backend\FunnelV2;

use App\Http\Controllers\Controller;
use App\Models\Pipeline;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Services\Funnel\FunnelBoard;
use App\Services\LeadMailService;
use App\Services\WhatsappGateway;
use App\Support\SapLeadsUi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Embudo de Venta — vista SAP (v2), «Vista general» (Embudo-vista.dc.html): tablero de conversaciones y leads
 * por etapa, con lista, filtros, KPIs y la «Ficha del lead» en modal (la Bandeja de leads incrustada).
 *
 * Los datos son los mismos del Embudo clásico (App\Services\Funnel\FunnelBoard). Las acciones usan los
 * endpoints JSON del clásico (admin.whatsapp-funnel.*: mover, nuevo chat, crear negocio, reasignar) y, para
 * las tarjetas de lead, los endpoints delgados de ActionsController.
 * Contrato: side-session-notes/contratos-leads-embudo-sap.md (sección FUNNEL).
 */
class BoardController extends Controller
{
    public function __construct(private FunnelBoard $board, private WhatsappGateway $gateway) {}

    public function index(Request $request)
    {
        $board = $this->board->load($request);
        $data = BoardPresenter::build($board);
        $user = $request->user();
        $can = fn (string $m, string $a) => $user && $user->hasPermission($m, $a);

        $accounts = WhatsappAccount::active()->orderBy('name')->get();
        $preferred = WhatsappAccount::funnelDefault();
        if ($preferred) {
            $accounts = $accounts->sortBy(fn ($a) => $a->id === $preferred->id ? 0 : 1)->values();
        }
        // Las plantillas solo existen en la API oficial: se toman de la primera cuenta Meta (igual que el clásico).
        $templateAccount = $accounts->first(fn (WhatsappAccount $a) => $this->gateway->supportsTemplates($a));
        $templates = $templateAccount
            ? $this->gateway->for($templateAccount)->approvedTemplates($templateAccount)
            : config('whatsapp.approved_templates', []);

        $users = User::orderBy('first_name')->get();
        $sender = app(LeadMailService::class)->sender();
        $pipeline = $board['pipeline'];

        $config = [
            'pipelineId' => $pipeline?->id,
            'pipelineName' => $pipeline?->name,
            'meId' => $user?->id,
            'canEdit' => $can('sales-funnel', 'edit'),
            // Tiempos de Configuración del embudo v2 (funnel.sla.*).
            'sla' => [
                'unansweredHours' => SettingsController::slaHours(),
                'redHours' => SettingsController::redHours(),
                'rules' => SettingsController::rules(),
            ],
            'canQuote' => $can('quotes', 'create'),
            'canLeadEdit' => $can('leads-inbox', 'edit'),
            'stages' => $data['stages'],
            'items' => $data['items'],
            'agents' => BoardPresenter::agents($users, $data['items'], $data['stages']),
            'accounts' => $accounts->map(fn (WhatsappAccount $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'phone' => $a->phone_number,
                'isQr' => $a->isQr(),
                'label' => $a->connectionLabel(),
                'canSend' => $a->canSend(),
                'preferred' => $preferred && $preferred->id === $a->id,
            ])->values()->all(),
            'preferredAccountId' => $preferred?->id,
            'templates' => array_values(array_map(fn ($t) => [
                'name' => (string) ($t['name'] ?? ''),
                'label' => (string) ($t['label'] ?? ($t['name'] ?? '')),
                'params' => array_values((array) ($t['params'] ?? [])),
                'body' => isset($t['body']) && is_string($t['body']) ? $t['body'] : null,
            ], (array) $templates)),
            'dealPipelines' => Pipeline::query()->deals()->orderBy('name')->get()
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'default' => (bool) $p->is_default])->values()->all(),
            'mail' => [
                'address' => $sender['address'] ?: null,
                'configured' => ! $sender['uses_default'],
            ],
            'urls' => [
                'index' => route('admin.funnel-v2.index'),
                'data' => route('admin.funnel-v2.data'),
                'newChat' => route('admin.whatsapp-funnel.new-chat'),
                // Embudo · Crear v2 (ui.sap_funnel_create): «Nuevo chat» abre esa pantalla en vez del diálogo.
                'create' => \App\Support\SapFunnelUi::createEnabled($user) && Route::has('admin.funnel-v2.create')
                    ? route('admin.funnel-v2.create', array_filter(['pipeline_id' => $pipeline?->id]))
                    : null,
                'convDeal' => route('admin.whatsapp-funnel.create-deal', ['conversation' => '__ID__']),
                'convAssign' => route('admin.whatsapp-funnel.reassign-agent', ['conversation' => '__ID__']),
                'leadDeal' => route('admin.funnel-v2.lead.deal', ['lead' => '__ID__']),
                'leadAssign' => route('admin.funnel-v2.lead.assign', ['lead' => '__ID__']),
                'settings' => route('admin.funnel-v2.settings'),
                'settingsClassic' => route('admin.whatsapp-funnel.settings'),
                'pipelines' => Route::has('admin.pipelines-v2.index') ? route('admin.pipelines-v2.index') : (Route::has('admin.pipelines.index') ? route('admin.pipelines.index') : null),
                'inbox' => $this->inboxUrl(),
                // Cotizaciones v2 directo (la clásica ignora la fecha de entrega); clásica solo si v2 no aplica al usuario.
                'quote' => \App\Support\SapQuotesUi::enabled($request->user()) ? route('admin.quotes-v2.create') : route('admin.quotes.create'),
                'dealShow' => Route::has('admin.deals-v2.show') ? route('admin.deals-v2.show', ['deal' => '__ID__']) : route('admin.deals.show', ['deal' => '__ID__']),
                'tableExport' => Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : null,
            ],
        ];

        return view('admin.funnel-v2.index', [
            'config' => $config,
            'pipelines' => $board['pipelines'],
            'pipeline' => $pipeline,
            'stages' => $board['stages'],
            'agentsMenu' => collect($config['agents']),
        ]);
    }

    /** Tarjetas y etapas del embudo (las mismas del index), para «Actualizar» y después de cada acción. */
    public function data(Request $request): JsonResponse
    {
        $board = $this->board->load($request);
        $data = BoardPresenter::build($board);

        return response()->json([
            'pipelineId' => $board['pipeline']?->id,
            'stages' => $data['stages'],
            'items' => $data['items'],
            'agents' => BoardPresenter::agents(User::orderBy('first_name')->get(), $data['items'], $data['stages']),
        ]);
    }

    /** «Abrir bandeja»: la Bandeja de leads v2 si está encendida para el usuario; si no, la clásica. */
    private function inboxUrl(): string
    {
        if (Route::has('admin.leads-v2.index') && SapLeadsUi::enabled()) {
            return route('admin.leads-v2.index');
        }

        return route('admin.leads-inbox.index');
    }
}
