{{-- Ficha del lead: etiquetas reutilizables (se guardan al momento; pasan al cliente al convertirlo). --}}
@php $canEditTags = (bool) auth()->user()?->hasPermission('leads-inbox', 'edit'); @endphp
<details class="lw-card lw-sec" data-sec="etiquetas" open>
    <summary class="lw-sec-h"><h3>Etiquetas</h3><span class="lw-sec-chev" aria-hidden="true"></span></summary>
    <div class="lw-sec-b">
        <x-erp.tag-picker :tags="$lead->tags" :url="route('admin.leads-inbox.tags.index', $lead)" :editable="$canEditTags" :key="'lead:' . $lead->id" />
    </div>
</details>
