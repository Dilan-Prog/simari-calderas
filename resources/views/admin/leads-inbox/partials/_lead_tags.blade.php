{{-- Ficha del lead: etiquetas reutilizables (se guardan al momento; pasan al cliente al convertirlo). --}}
@php $canEditTags = (bool) auth()->user()?->hasPermission('leads-inbox', 'edit'); @endphp
<details class="lw-card lw-sec" data-sec="etiquetas" open>
    <summary class="lw-sec-h"><h3>Etiquetas</h3><span class="lw-sec-chev" aria-hidden="true"></span></summary>
    <div class="lw-sec-b">
        {{-- Las del cliente ligado se leen de su ficha (ahí se cambian); no se copian al lead. --}}
        @if ($custTags = \App\Http\Controllers\Backend\LeadsV2\InboxDataController::customerTags($lead))
            <div class="lw-cust-tags"><x-erp.tag-chips :tags="$custTags" :max="50" /><span class="lw-from-cust">del cliente</span></div>
        @endif
        <x-erp.tag-picker :tags="$lead->tags" :url="route('admin.leads-inbox.tags.index', $lead)" :editable="$canEditTags" :key="'lead:' . $lead->id" />
    </div>
</details>
