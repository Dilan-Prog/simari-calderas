@extends('admin.layouts.master')
@section('title')
    Audiencias - Admin
@endsection
@include('admin.audiences._styles')
@push('scripts')
    @vite(['resources/js/admin/erp-crm.js'])
@endpush
@section('content')
    @php $authUser = auth()->user(); @endphp
    <div class="erp-page">
        <x-erp.page-header
            title="Audiencias"
            desc="Segmentos dinámicos de leads y clientes por reglas (etiquetas, origen, etapa, fechas...). Se recalculan solos; expórtalos a Google Ads / Meta o úsalos en Email marketing."
            :crumbs="[['Marketing', null], ['Audiencias', null]]">
            @if ($authUser->hasPermission('audiences', 'create'))
                <a class="erp-btn erp-btn--primary" href="{{ route('admin.audiences.create') }}">+ Nueva audiencia</a>
            @endif
        </x-erp.page-header>

        @if (session('success'))<div class="crm-flash ok" role="status">{{ session('success') }}</div>@endif
        @if (session('error'))<div class="crm-flash err" role="alert">{{ session('error') }}</div>@endif

        @if ($audiences->isNotEmpty() || $q !== '')
            <form method="GET" class="crm-toolbar-form" role="search" style="margin-bottom: 14px; display: flex; gap: 8px; flex-wrap: wrap;">
                <input class="erp-input" type="search" name="q" value="{{ $q }}" placeholder="Buscar audiencia por nombre" aria-label="Buscar audiencia" style="flex: 1 1 220px; max-width: 360px;">
                <button class="erp-btn" type="submit">Buscar</button>
                @if ($q !== '')<a class="erp-btn erp-btn--link" href="{{ route('admin.audiences.index') }}">Limpiar</a>@endif
            </form>
        @endif

        @if ($audiences->isEmpty())
            <x-erp.card>
                <x-erp.empty :title="$q !== '' ? 'Ninguna audiencia coincide con la búsqueda' : 'Aún no hay audiencias'"
                    text="Crea una audiencia combinando reglas: por ejemplo, leads de WhatsApp con la etiqueta «Distribuidor» sin actividad en 30 días.">
                    @if ($authUser->hasPermission('audiences', 'create'))
                        <a class="erp-btn erp-btn--primary" href="{{ route('admin.audiences.create') }}">+ Nueva audiencia</a>
                    @endif
                </x-erp.empty>
            </x-erp.card>
        @else
            <div class="aud-grid">
                @foreach ($audiences as $a)
                    @php $n = count($a->rules ?: []); @endphp
                    <article class="aud-card">
                        <div class="aud-card-top">
                            <a class="aud-card-name" href="{{ route('admin.audiences.show', $a) }}">{{ $a->name }}</a>
                            <x-erp.chip :tone="$a->entity === 'leads' ? 'info' : ($a->entity === 'customers' ? 'ok' : 'acc')" :label="$a->entity_label" />
                        </div>
                        @if ($a->description)<p class="aud-card-desc">{{ \Illuminate\Support\Str::limit($a->description, 140) }}</p>@endif
                        <div class="aud-count">{{ number_format($counts[$a->id] ?? 0) }}<small>contacto(s)</small></div>
                        <div class="aud-meta">
                            <span>{{ $n }} regla(s) · {{ $a->match === 'any' ? 'cualquiera' : 'todas' }}</span>
                            <span>Actualizada {{ $a->updated_at?->diffForHumans() }}</span>
                            @if ($a->emailList)<span>Lista: {{ $a->emailList->name }}</span>@endif
                        </div>
                        <div class="aud-actions">
                            <a class="erp-btn erp-btn--sm" href="{{ route('admin.audiences.show', $a) }}">Ver miembros</a>
                            @if ($authUser->hasPermission('audiences', 'edit'))
                                <a class="erp-btn erp-btn--sm" href="{{ route('admin.audiences.edit', $a) }}">Editar</a>
                            @endif
                            <a class="erp-btn erp-btn--sm" href="{{ route('admin.audiences.export', $a) }}">CSV</a>
                            @if ($authUser->hasPermission('audiences', 'delete'))
                                <form method="POST" action="{{ route('admin.audiences.destroy', $a) }}" data-crm-confirm="¿Eliminar la audiencia «{{ $a->name }}»? Los contactos no se borran.">
                                    @csrf @method('DELETE')
                                    <button class="erp-btn erp-btn--sm erp-btn--danger" type="submit">Eliminar</button>
                                </form>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
            <p class="aud-hint">Los conteos se recalculan cada 5 minutos como máximo.</p>
        @endif
    </div>
@endsection
