@extends('admin.layouts.master')
@section('title')
    {{ $audience->name }} - Audiencias - Admin
@endsection
@include('admin.audiences._styles')
@push('scripts')
    @vite(['resources/js/admin/erp-crm.js'])
@endpush
@section('content')
    @php $authUser = auth()->user(); @endphp
    <div class="erp-page">
        <x-erp.page-header
            :title="$audience->name"
            :desc="$audience->description"
            :crumbs="[['Marketing', null], ['Audiencias', route('admin.audiences.index')], [$audience->name, null]]">
            @if ($authUser->hasPermission('audiences', 'edit'))
                <a class="erp-btn" href="{{ route('admin.audiences.edit', $audience) }}">Editar reglas</a>
            @endif
            @if ($authUser->hasPermission('audiences', 'delete'))
                <form method="POST" action="{{ route('admin.audiences.destroy', $audience) }}" data-crm-confirm="¿Eliminar la audiencia «{{ $audience->name }}»? Los contactos no se borran." style="margin: 0;">
                    @csrf @method('DELETE')
                    <button class="erp-btn erp-btn--danger" type="submit">Eliminar</button>
                </form>
            @endif
        </x-erp.page-header>

        @if (session('success'))<div class="crm-flash ok" role="status">{{ session('success') }}</div>@endif
        @if (session('error'))<div class="crm-flash err" role="alert">{{ session('error') }}</div>@endif

        <div class="erp-grid erp-grid-3" style="margin-bottom: 16px;">
            <x-erp.card title="Contactos">
                <div class="aud-count">{{ number_format($count) }}<small>{{ $audience->entity_label }}</small></div>
                <p class="aud-hint">
                    Calculado {{ $audience->last_computed_at?->diffForHumans() ?? 'ahora' }} · se recalcula cada 5 min.
                    @if ($audience->entity === 'both') Sin repetir personas (por correo o teléfono). @endif
                </p>
            </x-erp.card>

            <x-erp.card title="Reglas" :sub="$audience->match === 'any' ? 'Cumplir cualquiera' : 'Cumplir todas'">
                @if ($ruleLabels->isEmpty())
                    <p class="aud-hint" style="margin: 0;">Sin reglas: incluye todos los {{ mb_strtolower($audience->entity_label) }}.</p>
                @else
                    <ul class="aud-rules">
                        @foreach ($ruleLabels as $label)<li>{{ $label }}</li>@endforeach
                    </ul>
                @endif
            </x-erp.card>

            <x-erp.card title="Exportar y usar">
                <div class="aud-export">
                    <a class="erp-btn erp-btn--sm" href="{{ route('admin.audiences.export', $audience) }}">CSV · Lista completa</a>
                </div>
                <form method="GET" action="{{ route('admin.audiences.export-match', $audience) }}" class="aud-export" style="margin-top: 8px;">
                    <button class="erp-btn erp-btn--sm" type="submit">CSV · Google Ads / Meta</button>
                    <label><input type="checkbox" name="hash" value="1"> con hash SHA-256</label>
                </form>
                <p class="aud-hint">Customer Match: correo en minúsculas y teléfono E.164. Con hash, los datos personales se normalizan y cifran con SHA-256 (país y C.P. van sin hash).</p>
                @if ($authUser->hasPermission('audiences', 'edit'))
                    <form method="POST" action="{{ route('admin.audiences.sync-list', $audience) }}" style="margin-top: 10px;">
                        @csrf
                        <button class="erp-btn erp-btn--sm erp-btn--primary" type="submit">Sincronizar con lista de correo</button>
                    </form>
                @endif
                @if ($audience->emailList)
                    <p class="aud-hint">
                        Lista ligada: <b>{{ $audience->emailList->name }}</b>
                        @if (\Illuminate\Support\Facades\Route::has('admin.email-marketing.index') && $authUser->hasPermission('email-marketing'))
                            · <a class="crm-link" href="{{ route('admin.email-marketing.index') }}">Ir a Email marketing</a>
                        @endif
                    </p>
                @else
                    <p class="aud-hint">Crea la lista «Audiencia: {{ $audience->name }}» con los clientes de la audiencia para usarla en campañas. Los leads sin registro de cliente se omiten.</p>
                @endif
            </x-erp.card>
        </div>

        <x-erp.worklist>
            <x-slot:toolbar>
                <form method="GET" class="crm-toolbar-form" role="search" style="display: flex; gap: 8px; flex-wrap: wrap; width: 100%;">
                    <input class="erp-input" type="search" name="q" value="{{ $search }}" placeholder="Buscar por nombre, empresa, correo o teléfono" aria-label="Buscar miembro" style="flex: 1 1 240px;">
                    <button class="erp-btn" type="submit">Buscar</button>
                    @if ($search !== '')<a class="erp-btn erp-btn--link" href="{{ route('admin.audiences.show', $audience) }}">Limpiar</a>@endif
                </form>
            </x-slot:toolbar>

            <div class="erp-table-wrap">
                <table class="erp-table aud-members">
                    <thead>
                        <tr><th>Tipo</th><th>Nombre</th><th>Empresa</th><th>Correo</th><th>Teléfono</th><th>Etiquetas</th></tr>
                    </thead>
                    <tbody>
                    @forelse ($members as $m)
                        <tr>
                            <td><span class="aud-type aud-type--{{ $m['type'] }}">{{ $m['type_label'] }}</span></td>
                            <td><a class="crm-link" href="{{ $m['url'] }}">{{ $m['name'] }}</a></td>
                            <td data-label="Empresa">{{ $m['company'] ?: '—' }}</td>
                            <td data-label="Correo">{{ $m['email'] ?: '—' }}</td>
                            <td data-label="Teléfono" class="crm-mono">{{ $m['phone'] ?: '—' }}</td>
                            <td>@include('admin.audiences._tags', ['tags' => $m['tags']])</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-erp.empty :title="$search !== '' ? 'Nadie coincide con la búsqueda' : 'Esta audiencia no tiene contactos'" text="Ajusta las reglas para incluir más contactos." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <x-slot:footer>
                <span>{{ number_format($members->total()) }} contacto(s)</span>
                {{ $members->links() }}
            </x-slot:footer>
        </x-erp.worklist>
    </div>
@endsection
