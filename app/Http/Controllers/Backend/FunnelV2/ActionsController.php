<?php

namespace App\Http\Controllers\Backend\FunnelV2;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\Setting;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Services\DealService;
use App\Services\LeadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Embudo de Venta v2: endpoints JSON delgados para lo que el Embudo clásico solo resuelve con redirección
 * (la bandeja de leads) o con un formulario completo (Configuración). Llaman a los mismos servicios:
 *  - Asignar el lead → LeadService::assign (igual que admin.leads-inbox.assign; también mueve la conversación).
 *  - Convertir en negocio → DealService::create ligado al lead (deals.lead_id + leads.deal_id), con nombre,
 *    embudo de negocios y monto del modal del diseño; si el lead tiene conversación sin negocio, se liga también.
 *  - Configuración → la cuenta de WhatsApp preferida (funnel.whatsapp_account_id, misma clave y reglas que
 *    FunnelSettingsController::update). El buzón de correo se sigue cambiando en la pantalla clásica.
 * Las tarjetas de conversación sin lead usan los endpoints clásicos (admin.whatsapp-funnel.*).
 */
class ActionsController extends Controller
{
    public function assignLead(Request $request, Lead $lead): JsonResponse
    {
        $data = $request->validate(['assigned_to' => 'nullable|exists:users,id']);
        app(LeadService::class)->assign($lead, $data['assigned_to'] ?? null);

        return response()->json(['success' => true, 'lead_id' => $lead->id, 'assigned_to' => $lead->assigned_to]);
    }

    public function leadDeal(Request $request, Lead $lead): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'pipeline_id' => 'required|exists:pipelines,id',
            'amount' => 'nullable|numeric|min:0',
        ]);

        if ($lead->deal_id && $lead->deal()->exists()) {
            return response()->json(['message' => 'Este lead ya tiene un negocio vinculado.'], 422);
        }
        $pipeline = Pipeline::find($data['pipeline_id']);
        if ($pipeline->channel !== Pipeline::CHANNEL_DEALS) {
            return response()->json(['message' => 'Ese embudo no es de Negocios.', 'errors' => ['pipeline_id' => ['Ese embudo no es de Negocios.']]], 422);
        }

        $deal = app(DealService::class)->create([
            'pipeline_id' => $pipeline->id,
            'name' => $data['name'],
            'amount' => $data['amount'] ?? 0,
            'currency' => 'MXN',
            'owner_id' => $lead->assigned_to ?? $request->user()?->id,
            'customer_id' => $lead->customer_id,
            'lead_id' => $lead->id,
            'company_snapshot' => $lead->contact_company,
            'contact_snapshot_name' => $lead->contact_name,
            'contact_snapshot_email' => $lead->contact_email,
            'contact_snapshot_phone' => $lead->phone_normalized ?: $lead->contact_phone,
            'source' => $lead->source,
            'status' => 'open',
        ]);

        $lead->update(['deal_id' => $deal->id]);
        if ($lead->whatsapp_conversation_id) {
            WhatsappConversation::whereKey($lead->whatsapp_conversation_id)->whereNull('deal_id')->update(['deal_id' => $deal->id]);
        }

        return response()->json([
            'success' => true,
            'deal' => ['id' => $deal->id, 'folio' => $deal->folio, 'name' => $deal->name],
            'redirect' => Route::has('admin.deals-v2.show') ? route('admin.deals-v2.show', $deal) : route('admin.deals.show', $deal),
        ]);
    }

    public function settings(Request $request): JsonResponse
    {
        $data = $request->validate(['whatsapp_account_id' => ['nullable', 'integer', 'exists:whatsapp_accounts,id']]);

        $accountId = $data['whatsapp_account_id'] ?? null;
        if ($accountId && ! WhatsappAccount::active()->whereKey($accountId)->exists()) {
            return response()->json(['message' => 'Esa cuenta de WhatsApp está inactiva.', 'errors' => ['whatsapp_account_id' => ['Esa cuenta de WhatsApp está inactiva.']]], 422);
        }

        Setting::updateOrCreate(['key' => 'funnel.whatsapp_account_id'], [
            'value' => $accountId ? (string) $accountId : null,
            'type' => 'string',
            'group_name' => 'integraciones',
            'is_public' => false,
            'updated_by_user_id' => $request->user()?->id,
        ]);
        // Setting::set vuelve a escribir el mismo valor y limpia la caché estática (funnelDefault() lee el nuevo).
        Setting::set('funnel.whatsapp_account_id', $accountId ? (string) $accountId : null, $request->user()?->id);

        return response()->json(['success' => true, 'whatsapp_account_id' => $accountId]);
    }
}
