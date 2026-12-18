@extends('admin.layouts.master')
@section('title', $verb . ' · ' . $label)
@section('content')
{{-- Directorios › {módulo} › Editar / Eliminar: pantalla inicial en la misma ventana (sin ventana flotante):
     «¿Qué … quieres …?», un campo con la lupa F4 estándar y Continuar. --}}
@php
    $eliminar = $accion === 'eliminar';
    $question = '¿Qué ' . $noun[0] . ' quieres ' . ($eliminar ? 'eliminar' : 'editar') . '?';
    $okLabel = $eliminar ? 'Continuar a eliminar' : 'Abrir en Editar';
@endphp
<x-sap.page :title="$verb . ' ' . $noun[0]" :module="$label" :back="$backUrl"
            :breadcrumb="[['label' => $label, 'url' => $backUrl], ['label' => $verb, 'url' => null]]" :actions="[]"
            status="Elige el registro con la lupa (F4) y presiona Continuar" :status-meta="$label . ' · ' . $verb">
    <main class="sapnav-home sap-pick" aria-label="{{ $verb }} {{ $noun[0] }}"
          data-nav-pick data-rows-url="{{ $rowsUrl }}" data-go-template="{{ $goTemplate }}" data-accion="{{ $accion }}">
        <section class="sap-pick__card" aria-labelledby="sap-pick-q">
            <h2 id="sap-pick-q" class="sap-pick__q">{{ $question }}</h2>
            <p class="sap-pick__hint">Búscalo con la lupa o presiona F4 en el campo. Enter continúa.</p>
            <div class="sap-pick__dates">
                <div class="sap-field"><label class="sap-label" for="sap-pick-created">Creado el</label><input type="text" id="sap-pick-created" data-nav-pick-created readonly tabindex="-1" value="—" aria-readonly="true"></div>
                <div class="sap-field"><label class="sap-label" for="sap-pick-updated">Última edición</label><input type="text" id="sap-pick-updated" data-nav-pick-updated readonly tabindex="-1" value="—" aria-readonly="true"></div>
            </div>
            <x-sap.f4-field name="registro" id="sap-pick-field" :label="ucfirst($noun[0])" entity="nav-pick" :url="$rowsUrl"
                            :title="$verb . ' ' . $noun[0] . ' · Elige el registro'" placeholder="Elige con la lupa (F4)" required />
            @if ($eliminar)
                <p class="sap-pick__note">Al continuar se abre la ficha con su revisión de eliminación («Dónde se usa», «Desactivar en su lugar»). Todavía no se borra nada.</p>
            @endif
            <div class="sap-pick__foot">
                <button type="button" class="sap-btn sap-btn--primary" data-nav-pick-go disabled>{{ $okLabel }}</button>
                <a href="{{ $backUrl }}" class="sap-btn">Cancelar</a>
            </div>
        </section>
    </main>
</x-sap.page>
@endsection
@push('styles')
<style>
.sap-pick { display: block; padding: 16px; background: #f5f6f7; }
.sap-pick__card { width: 100%; box-sizing: border-box; background: #fff; border: 1px solid #d4d7dc; border-radius: 8px; padding: 18px 20px 16px; }
.sap-pick__card .sap-f4 { max-width: 640px; }
.sap-pick__q { margin: 0 0 4px; font-size: 18px; font-weight: 800; color: #17191c; }
.sap-pick__hint { margin: 0 0 16px; font-size: 12.5px; color: #6b7280; }
.sap-pick__dates { display: flex; gap: 12px; max-width: 640px; margin-bottom: 12px; }
.sap-pick__dates .sap-field { flex: 1; }
.sap-pick__dates input { width: 100%; box-sizing: border-box; height: 30px; padding: 0 10px; border: 1px solid #e3e6ea; border-radius: 6px; background: #f3f4f6; color: #4b5563; font: 500 13px Inter, sans-serif; cursor: default; }
.sap-pick__note { margin: 12px 0 0; font-size: 12.5px; color: #4b5563; }
.sap-pick__foot { display: flex; justify-content: flex-start; gap: 8px; margin-top: 18px; padding-top: 14px; border-top: 1px solid #e6e8eb; }
</style>
@endpush
@push('scripts')
<script>
(function () {
    'use strict';
    var host = document.querySelector('[data-nav-pick]');
    if (!host) return;
    var field = document.getElementById('sap-pick-field');
    var go = host.querySelector('[data-nav-pick-go]');
    var eliminar = host.getAttribute('data-accion') === 'eliminar';
    function status(t, tone) { if (window.SAP && typeof SAP.status === 'function') SAP.status(t, tone || 'info'); }
    function current() {
        var input = field && field.querySelector('[data-f4-hidden] input');
        var display = field && field.querySelector('[data-f4-display]');
        return input && input.value ? { id: input.value, label: display && display.value ? display.value : input.value } : null;
    }
    var cIn = host.querySelector('[data-nav-pick-created]'), uIn = host.querySelector('[data-nav-pick-updated]');
    var lastId = null;
    // Fechas de solo lectura del registro elegido: se piden a la misma lista (búsqueda por id).
    function dates() {
        var c = current(), id = c ? c.id : null;
        if (id === lastId) return;
        lastId = id;
        cIn.value = '—'; uIn.value = '—';
        if (!id) return;
        var base = host.getAttribute('data-rows-url');
        fetch(base + (base.indexOf('?') < 0 ? '?' : '&') + 'q=' + encodeURIComponent(id), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin'
        }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
            if (!d || lastId !== id) return;
            var row = (d.rows || []).filter(function (x) { return String(x.id) === String(id); })[0];
            if (!row) return;
            cIn.value = row.created || '—';
            uIn.value = row.updated || '—';
        }).catch(function () {});
    }
    function sync() { go.disabled = !current(); dates(); }
    function proceed() {
        var chosen = current();
        if (!chosen) { status('Elige un registro con la lupa (F4).', 'warn'); return; }
        status((eliminar ? 'Abriendo para eliminar: ' : 'Abriendo para editar: ') + chosen.label + '…', 'info');
        window.location.href = host.getAttribute('data-go-template').replace('__ID__', encodeURIComponent(chosen.id));
    }
    if (field) {
        field.addEventListener('sap:f4-change', sync);
        field.addEventListener('change', sync);
        field.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && current()) { e.preventDefault(); proceed(); }
        });
    }
    go.addEventListener('click', proceed);
    // El foco arranca en el campo: F4 abre la lupa de inmediato.
    window.addEventListener('load', function () {
        var d = field && field.querySelector('[data-f4-display]');
        if (d) d.focus();
        sync();
    });
})();
</script>
@endpush
