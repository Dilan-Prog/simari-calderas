@extends('admin.layouts.master')
@section('title', $verb . ' · ' . $label)
@section('content')
{{-- Directorios › {módulo} › Editar / Eliminar: la lupa (F4) estándar para elegir el registro (aprobado en el Artifacts). --}}
<x-sap.page :title="$verb . ' ' . $noun[0]" :module="$label" :back="$backUrl"
            :breadcrumb="[['label' => $label, 'url' => $backUrl], ['label' => $verb, 'url' => null]]" :actions="[]"
            status="Elige un registro para continuar" :status-meta="$label . ' · ' . $verb">
    <main class="sapnav-home" aria-label="{{ $verb }} {{ $noun[0] }}"
          data-nav-pick data-rows-url="{{ $rowsUrl }}" data-back-url="{{ $backUrl }}" data-accion="{{ $accion }}"
          data-title="{{ $verb }} {{ $noun[0] }} · Elige el registro" data-noun="{{ $noun[0] }}">
        <div style="padding:24px;font-size:13px;color:#4b5563">
            Elige el registro en la ventana.
            <button type="button" class="sap-btn" data-nav-pick-open style="margin-left:8px">Abrir la lista (F4)</button>
        </div>
    </main>
</x-sap.page>
@endsection
@push('scripts')
<script>
(function () {
    'use strict';
    var host = document.querySelector('[data-nav-pick]');
    if (!host) return;
    var eliminar = host.getAttribute('data-accion') === 'eliminar';
    var going = false;
    function status(t, tone) { if (window.SAP && typeof SAP.status === 'function') SAP.status(t, tone || 'info'); }
    function openPick() {
        if (!window.SAP || !SAP.f4 || !SAP.f4.open) return;
        SAP.f4.open({
            title: host.getAttribute('data-title'),
            url: host.getAttribute('data-rows-url'),
            okLabel: eliminar ? 'Continuar a eliminar' : 'Abrir en Editar',
            width: '860px',
            onSelect: function (rows) {
                var r = rows && rows[0];
                if (!r || !r.go) return;
                going = true;
                status((eliminar ? 'Abriendo para eliminar: ' : 'Abriendo para editar: ') + (r.label || r.id) + '…', 'info');
                window.location.href = r.go;
            },
            // Cancelar / Esc: regresa a la lista del módulo.
            onClose: function () { if (!going) window.location.href = host.getAttribute('data-back-url'); }
        });
    }
    var btn = host.querySelector('[data-nav-pick-open]');
    if (btn) btn.addEventListener('click', openPick);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', openPick); else openPick();
})();
</script>
@endpush
