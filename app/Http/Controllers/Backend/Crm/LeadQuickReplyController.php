<?php

namespace App\Http\Controllers\Backend\Crm;

use App\Http\Controllers\Controller;
use App\Models\LeadQuickReply;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Bandeja de leads > Respuestas rápidas: crear, editar, ordenar y elegir canales (WhatsApp API, QR, Correo). */
class LeadQuickReplyController extends Controller
{
    public function index()
    {
        $replies = LeadQuickReply::supported()
            ? LeadQuickReply::query()->orderBy('sort_order')->orderBy('id')->get()
            : collect();

        return view('admin.leads-inbox.quick-replies', [
            'replies'   => $replies,
            'channels'  => LeadQuickReply::CHANNELS,
            'supported' => LeadQuickReply::supported(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(LeadQuickReply::supported(), 404);
        $data = $this->validated($request);
        $data['sort_order'] ??= ((int) LeadQuickReply::max('sort_order')) + 10;
        LeadQuickReply::create($data);

        return redirect()->route('admin.leads-inbox.quick-replies.index')->with('success', 'Respuesta rápida creada.');
    }

    public function update(Request $request, LeadQuickReply $reply)
    {
        $data = $this->validated($request);
        $data['sort_order'] ??= $reply->sort_order;
        $reply->update($data);

        return redirect()->route('admin.leads-inbox.quick-replies.index')->with('success', 'Respuesta rápida actualizada.');
    }

    public function destroy(LeadQuickReply $reply)
    {
        $reply->delete();

        return redirect()->route('admin.leads-inbox.quick-replies.index')->with('success', 'Respuesta rápida eliminada.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'       => 'required|string|max:60',
            'body'       => 'required|string|max:4000',
            'channels'   => 'required|array|min:1',
            'channels.*' => ['string', Rule::in(array_keys(LeadQuickReply::CHANNELS))],
            'sort_order' => 'nullable|integer|min:0|max:100000',
        ], [
            'channels.required' => 'Elige al menos un canal donde estará activa.',
            'channels.min'      => 'Elige al menos un canal donde estará activa.',
        ]);

        $data['name'] = trim($data['name']);
        $data['body'] = trim($data['body']);
        $data['channels'] = array_values(array_unique($data['channels']));
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
