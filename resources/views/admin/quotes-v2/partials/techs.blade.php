{{-- Lista de técnicos (Cotizacion-crear.dc.html, techView): con la pestaña de cabecera «Servicio técnico» activa ocupa
     el lugar de las partidas. Marcar asigna (varios) → service_technician_ids[]. Filas de la ayuda F4 «technicians»
     (?date= fecha del servicio, ?quote_id=). Lógica: quotes-techs.js. «Ver partidas» / «Ver técnicos» alternan. --}}
@php
    $techHeads = [
        ['Asignar', 'Marca para asignar el técnico al servicio', 'c'],
        ['Clave', 'users.id del técnico', ''],
        ['Técnico', 'Nombre del técnico', ''],
        ['Especialidad', 'Puesto del técnico (users.position)', ''],
        ['Zona', 'Zona o ciudad donde trabaja', ''],
        ['Serv. semana', 'Servicios técnicos asignados esa semana', 'r'],
        ['Estado', 'Disponible · Ocupado (tiene servicio esa fecha) · Vacaciones · Inactivo', ''],
    ];
@endphp
<div class="qd-techlink" id="qdTechLink" hidden>
    <span class="qd-muted">Servicio técnico · estás viendo las partidas</span>
    <button type="button" class="qd-lnk" data-qt-show="techs">Ver técnicos</button>
</div>
<section class="qt" id="qdTechs" aria-label="Técnicos disponibles" hidden>
    <div class="qt-head">
        <b class="qt-title" data-qt-title>Técnicos disponibles · 0 asignados</b>
        <span class="qt-sub" data-qt-sub>Cargando técnicos…</span>
        <button type="button" class="qd-lnk qt-toggle" data-qt-show="items">Ver partidas</button>
    </div>
    <div class="qt-scroll">
        <table class="qt-tbl" role="grid" aria-label="Técnicos disponibles">
            <colgroup><col style="width:62px"><col style="width:84px"><col><col><col style="width:104px"><col style="width:104px"><col style="width:104px"></colgroup>
            <thead><tr>
                @foreach ($techHeads as [$hl, $ht, $ha])
                    <th scope="col" class="{{ $ha === 'c' ? 'qt-c' : ($ha === 'r' ? 'qt-r' : '') }}" title="{{ $ht }}">{{ $hl }}</th>
                @endforeach
            </tr></thead>
            <tbody data-qt-body><tr><td colspan="7" class="qd-muted">Cargando técnicos…</td></tr></tbody>
        </table>
    </div>
    <div class="qt-foot" role="toolbar" aria-label="Acciones de técnicos">Marca la casilla para asignar o quitar · el campo «Técnicos» de la cabecera muestra los asignados</div>
</section>
