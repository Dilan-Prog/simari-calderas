{{-- Pestañas de la ficha después de Resumen (M.tabs del diseño). Viven dentro del <form> para que «Factura del proveedor»
     se guarde con Editar; las demás son de consulta. --}}
@php
    $canPayNow = $pid && $open && $balance > 0 && $can('payments', 'create');
    $payTip = ! $pid ? 'Guarda la cuenta por pagar para registrar pagos'
        : ($canPayNow ? 'Registrar un pago y aplicarlo a este documento' : ($cancelled ? $p->number . ' está cancelada: no admite pagos' : $p->number . ' no tiene saldo pendiente'));
    $cur = $p->currency ?: 'MXN';
    $supName = $p->supplier_id ? $header['supplier'] : null;
@endphp

{{-- ===== Pagos aplicados ===== --}}
<div class="pyf-secs" data-sap-tab-panel="pagos" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Pagos aplicados">
        <div class="pyf-sec__h">
            <span class="pyf-sec__t">Pagos aplicados a {{ $p->number ?: 'este documento' }}</span>
            <span class="pyf-sec__meta">Aplicado en {{ $cur }}</span>
            <button type="button" class="pyf-act" data-pyf-act="pay" title="{{ $payTip }}" @disabled(! $canPayNow)>+ Registrar pago</button>
        </div>
        <div class="pyf-tbl-wrap">
            <table class="pyf-tbl">
                <thead><tr><th>PAGO</th><th>FECHA</th><th>MÉTODO / REFERENCIA</th><th class="is-r">APLICADO ({{ $cur }})</th><th>ESTATUS</th></tr></thead>
                <tbody>
                    @foreach ($payRows as $r)
                        <tr>
                            <td class="pyf-mono"><b>@if ($r['url'])<a class="pyf-lnk" href="{{ $r['url'] }}">{{ $r['number'] }}</a>@else{{ $r['number'] }}@endif</b></td>
                            <td>{{ $r['date'] }}</td>
                            <td>{{ $r['method'] }}</td>
                            <td class="is-r">{{ $r['amount'] }}</td>
                            <td><span class="pyf-pill" style="color: {{ $r['status'][1][0] }}; background: {{ $r['status'][1][1] }};">{{ $r['status'][0] }}</span></td>
                        </tr>
                    @endforeach
                    @if (count($payRows))
                        <tr class="is-total"><td><b>Total pagado</b></td><td></td><td></td><td class="is-r"><b>{{ $paidTotal }}</b></td><td></td></tr>
                    @endif
                </tbody>
            </table>
        </div>
        <p class="pyf-note">{{ count($payRows) ? 'Para quitar una aplicación, ábrela desde el pago (Pagos › Aplicación).' : 'Aún no hay pagos aplicados. Registra un pago y aplícalo a este documento para reducir su saldo.' }}</p>
    </section>
</div>

{{-- ===== Antigüedad ===== --}}
<div class="pyf-secs" data-sap-tab-panel="antiguedad" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="Documentos abiertos del proveedor">
        <div class="pyf-sec__h">
            <span class="pyf-sec__t">Documentos abiertos con {{ $supName ?: 'el proveedor' }}</span>
            <span class="pyf-sec__meta">Del reporte «Antigüedad de saldos» filtrado por proveedor</span>
        </div>
        <div class="pyf-tbl-wrap">
            <table class="pyf-tbl">
                <thead><tr><th>FOLIO</th><th>FACTURA PROV.</th><th>VENCIMIENTO</th><th class="is-r">DÍAS VENCIDO</th><th>TRAMO</th><th class="is-r">SALDO (MXN EQUIV.)</th></tr></thead>
                <tbody>
                    @foreach ($agingDocs as $d)
                        <tr @class(['is-cur' => $d['current']])>
                            <td class="pyf-mono">@if ($d['current'])<b>{{ $d['number'] }}</b>@else<a class="pyf-lnk" href="{{ $d['url'] }}">{{ $d['number'] }}</a>@endif</td>
                            <td class="pyf-mono">{{ $d['invoice'] }}</td>
                            <td>{{ $d['due'] }}</td>
                            <td class="is-r">{{ $d['days'] }}</td>
                            <td>{{ $d['bucket'] }}</td>
                            <td class="is-r">{{ $d['balance'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="pyf-note">{{ count($agingDocs) ? 'Tramos: Vigente, 1-30, 31-60, 61-90 y +90 días de vencido. Montos en USD al tipo de cambio del documento.' : 'Sin saldos abiertos con este proveedor.' }}</p>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Antigüedad del proveedor">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Antigüedad del proveedor</span></div>
        @include('admin.payables-v2.ficha._kv', ['rows' => $agingSide ?: [['l' => 'Total', 'v' => '$0.00']], 'idp' => null])
        <p class="pyf-note">El reporte completo de todos los proveedores está en la pestaña «Antigüedad de saldos» del módulo.</p>
    </section>
</div>

{{-- ===== Estado de cuenta ===== --}}
<div class="pyf-secs" data-sap-tab-panel="estado" hidden>
    @forelse ($statement as $g)
        <section class="pyf-sec pyf-sec--main" aria-label="Estado de cuenta {{ $g['currency'] }}">
            <div class="pyf-sec__h">
                <span class="pyf-sec__t">Estado de cuenta · {{ $supName }}</span>
                <span class="pyf-sec__meta">{{ $g['period'] }}</span>
                @if ($loop->first && $p->supplier_id && \Illuminate\Support\Facades\Route::has('admin.payables.statement'))
                    <a class="pyf-act" href="{{ route('admin.payables.statement', $p->supplier_id) }}" target="_blank" rel="noopener" title="Se abre el estado de cuenta en vista de impresión">Imprimir / PDF</a>
                @endif
            </div>
            <div class="pyf-tbl-wrap">
                <table class="pyf-tbl">
                    <thead><tr><th>FECHA</th><th>DOCUMENTO</th><th>CONCEPTO</th><th class="is-r">CARGOS</th><th class="is-r">ABONOS</th><th class="is-r">SALDO</th></tr></thead>
                    <tbody>
                        @foreach ($g['lines'] as $l)
                            <tr @class(['is-cur' => $l['current']])>
                                <td>{{ $l['date'] }}</td>
                                <td class="pyf-mono">@if ($l['url'] && ! $l['current'])<a class="pyf-lnk" href="{{ $l['url'] }}">{{ $l['number'] }}</a>@else{{ $l['number'] }}@endif</td>
                                <td>{{ $l['concept'] }}</td>
                                <td class="is-r">{{ $l['charge'] }}</td>
                                <td class="is-r">{{ $l['credit'] }}</td>
                                <td class="is-r"><b>{{ $l['balance'] }}</b></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <section class="pyf-sec pyf-sec--side" aria-label="Totales del periodo {{ $g['currency'] }}">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Totales del periodo</span><span class="pyf-sec__meta">{{ $g['currency'] }}</span></div>
            @include('admin.payables-v2.ficha._kv', ['rows' => $g['side'], 'idp' => null])
        </section>
    @empty
        <section class="pyf-sec pyf-sec--wide" aria-label="Estado de cuenta">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Estado de cuenta · {{ $supName ?: 'proveedor' }}</span></div>
            <p class="pyf-empty">{{ $supName ? 'Sin movimientos con este proveedor.' : 'Elige un proveedor para ver su estado de cuenta.' }}</p>
        </section>
    @endforelse
</div>

{{-- ===== Flujo de documentos ===== --}}
<div class="pyf-secs" data-sap-tab-panel="flujo" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Flujo del documento">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Flujo del documento</span></div>
        @if (count($flow))
            <ol class="pyf-flow">
                @foreach ($flow as $i => $n)
                    <li class="pyf-flow__i {{ $n['hl'] ? 'is-hl' : '' }}">
                        <span class="pyf-flow__n">{{ $i + 1 }}</span>
                        <span class="pyf-flow__txt">
                            @if ($n['url'] && ! $n['hl'])<a class="pyf-lnk" href="{{ $n['url'] }}">{{ $n['t'] }}</a>@else<b>{{ $n['t'] }}</b>@endif
                            <span class="pyf-flow__sub">{{ $n['sub'] }}</span>
                        </span>
                        <span class="pyf-pill" style="color: {{ $n['tone'][0] }}; background: {{ $n['tone'][1] }};">{{ $n['chip'] }}</span>
                        <span class="pyf-flow__right">{{ $n['right'] }}</span>
                    </li>
                @endforeach
            </ol>
        @else
            <p class="pyf-empty">El flujo se arma al guardar: orden de compra → esta cuenta por pagar → pagos.</p>
        @endif
    </section>
</div>

{{-- ===== Programación de pago (Próximamente: sin campos editables) ===== --}}
<div class="pyf-secs" data-sap-tab-panel="programacion" hidden>
    <section class="pyf-sec pyf-sec--side pyf-sec--soon" aria-label="Pago programado" data-pyf-soon>
        <div class="pyf-sec__h"><span class="pyf-sec__t">Pago programado</span><span class="sap-soon">Próximamente</span></div>
        @include('admin.payables-v2.ficha._kv', ['idp' => null, 'rows' => [
            ['l' => 'Fecha programada', 'v' => '—', 'c' => '#9ca3af'], ['l' => 'Monto a pagar', 'v' => '—', 'c' => '#9ca3af'],
            ['l' => 'Cuenta de origen', 'v' => '—', 'c' => '#9ca3af'], ['l' => 'Autoriza', 'v' => '—', 'c' => '#9ca3af'],
            ['l' => 'Corrida de pagos', 'v' => '—', 'c' => '#9ca3af'],
        ]])
        <p class="pyf-note">Disponible próximamente: programación y autorización de pagos en corridas semanales. Hoy el pago se registra al hacerlo, desde «Pagos aplicados».</p>
    </section>
</div>

{{-- ===== Factura del proveedor =====
     Campos pv_* → FinanceCfdi::for('payable', id) (se guardan con Crear / Editar). Tabla XML / PDF → FinanceAttachment
     kinds cfdi_xml / cfdi_pdf: la pinta payables-ficha.js con PYF_CONFIG.cfRows; adjuntar va a payables-v2.cfdi.store
     (llena los campos desde el XML), Ver / Quitar con SAP.files. Solo con permiso payables·edit se adjunta o quita. --}}
@php
    $cfDis = ! $pid ? 'Guarda la cuenta por pagar para adjuntar el XML o el PDF de la factura'
        : (! $canFiles ? 'Tu rol no puede adjuntar archivos a cuentas por pagar' : ($cancelled ? $p->number . ' está cancelada: no admite cambios' : null));
    $docDis = ! $pid ? 'Guarda la cuenta por pagar para subir documentos' : (! $canFiles ? 'Tu rol no puede subir archivos a cuentas por pagar' : null);
@endphp
<div class="pyf-secs" data-sap-tab-panel="factura" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="CFDI recibido del proveedor">
        <div class="pyf-sec__h"><span class="pyf-sec__t">CFDI recibido del proveedor</span></div>
        <div class="pyf-warn" role="alert" id="pyfCfdiWarn" @if (! $cfdiWarn) hidden @endif>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 8v4M12 16h.01"></path></svg>
            <span id="pyfCfdiWarnText">{{ $cfdiWarn }}</span>
        </div>
        <div class="pyf-grid">
            @include('admin.payables-v2.ficha._field', ['fid' => 'pv_uuid', 'label' => 'Folio fiscal (UUID)', 'mono' => true, 'full' => true, 'tab' => 'factura',
                'hint' => '36 caracteres · se llena solo al adjuntar el XML', 'value' => $cfdi['pv_uuid'], 'maxlength' => 36])
            @include('admin.payables-v2.ficha._field', ['fid' => 'pv_series_folio', 'label' => 'Serie y folio', 'mono' => true, 'tab' => 'factura', 'value' => $cfdi['pv_series_folio'], 'maxlength' => 60])
            @include('admin.payables-v2.ficha._field', ['fid' => 'pv_issue_date', 'label' => 'Fecha de emisión del CFDI', 'type' => 'date', 'tab' => 'factura',
                'hint' => 'DD/MM/AAAA · F4 abre el calendario', 'value' => $cfdi['pv_issue_date']])
            @include('admin.payables-v2.ficha._field', ['fid' => 'pv_issuer_rfc', 'label' => 'RFC emisor', 'mono' => true, 'tab' => 'factura', 'hint' => '12 o 13 caracteres',
                'value' => $cfdi['pv_issuer_rfc'], 'maxlength' => 13])
            @include('admin.payables-v2.ficha._field', ['fid' => 'pv_total', 'label' => 'Total del CFDI', 'mono' => true, 'tab' => 'factura', 'hint' => 'Debe coincidir con el total de la cuenta por pagar',
                'value' => $cfdi['pv_total'], 'inputmode' => 'decimal'])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--main" aria-label="XML y PDF de la factura" data-pyf-files="cf">
        <div class="pyf-sec__h">
            <span class="pyf-sec__t">XML y PDF de la factura</span>
            <span class="pyf-sec__meta">XML timbrado y su PDF · máx. 10 MB</span>
            <span class="pyf-ftools" role="toolbar" aria-label="Archivos de la factura">
                <button type="button" class="pyf-act pyf-act--ic" data-pyf-ftool="view" title="Vista previa del XML o PDF elegido.">Ver</button>
                @if ($canFiles)
                    <button type="button" class="pyf-act pyf-act--ic" data-pyf-ftool="remove" title="Quita el archivo elegido de la factura (pide confirmación).">Quitar</button>
                @endif
            </span>
            @if ($canFiles)
                <button type="button" class="pyf-act" data-pyf-ftool="add" title="{{ $cfDis ?: 'Adjuntar el XML timbrado (llena los datos del CFDI) o su PDF' }}" @disabled($cfDis)>+ Adjuntar XML / PDF</button>
            @endif
        </div>
        <div class="pyf-tbl-wrap">
            <table class="pyf-tbl pyf-tbl--files" aria-label="XML y PDF de la factura">
                <thead><tr><th>ARCHIVO</th><th>TIPO</th><th class="is-r">TOTAL DEL XML</th><th>VALIDACIÓN</th><th>FECHA</th><th>SUBIDO POR</th><th class="is-r">TAMAÑO</th></tr></thead>
                <tbody data-pyf-rows></tbody>
            </table>
        </div>
        <p class="pyf-empty" data-pyf-empty>{{ $pid ? 'Sin XML ni PDF. Adjunta el XML timbrado del proveedor: llena UUID, serie y folio, fecha, RFC emisor y total, y valida el total contra la cuenta por pagar.' : 'Guarda la cuenta por pagar para adjuntar el XML timbrado y su PDF.' }}</p>
        <p class="pyf-note" data-pyf-xmlnote hidden></p>
    </section>
</div>

{{-- ===== Archivos =====
     FinanceAttachment::for('payable', id) que no son del CFDI (otro y comprobantes de pago). «+ Subir documento» con
     SAP.files.upload (kind otro) a admin.finance-attachments.store; Ver / Descargar / Eliminar con SAP.files. --}}
<div class="pyf-secs" data-sap-tab-panel="archivos" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Documentos de la cuenta por pagar" data-pyf-files="docs">
        <div class="pyf-sec__h">
            <span class="pyf-sec__t">Documentos de {{ $p->number ?: 'la cuenta por pagar' }}</span>
            <span class="pyf-sec__meta">PDF, XML, JPG, PNG o XLSX · máx. 10 MB por archivo</span>
            <span class="pyf-ftools" role="toolbar" aria-label="Documentos">
                <button type="button" class="pyf-act pyf-act--ic" data-pyf-ftool="view" title="Vista previa del documento elegido (también: doble clic o clic en el nombre).">Ver</button>
                <button type="button" class="pyf-act pyf-act--ic" data-pyf-ftool="download" title="Descarga el documento elegido.">Descargar</button>
                @if ($canFiles)
                    <button type="button" class="pyf-act pyf-act--ic" data-pyf-ftool="remove" title="Quita el documento elegido (pide confirmación).">Eliminar</button>
                @endif
            </span>
            @if ($canFiles)
                <button type="button" class="pyf-act" data-pyf-ftool="add" title="{{ $docDis ?: 'Subir un documento: orden de compra, remisión, conciliación, etc.' }}" @disabled($docDis)>+ Subir documento</button>
            @endif
        </div>
        <div class="pyf-tbl-wrap">
            <table class="pyf-tbl pyf-tbl--files" aria-label="Documentos">
                <thead><tr><th>ARCHIVO</th><th>TIPO</th><th>FECHA</th><th>SUBIDO POR</th><th class="is-r">TAMAÑO</th></tr></thead>
                <tbody data-pyf-rows></tbody>
            </table>
        </div>
        <p class="pyf-empty" data-pyf-empty>{{ $pid ? 'Sin documentos. Arrastra un archivo a «+ Subir documento»: orden de compra, remisión, conciliación, etc.' : 'Guarda la cuenta por pagar para subir documentos: la tabla queda vacía hasta entonces.' }}</p>
    </section>
</div>

{{-- ===== Historial ===== --}}
<div class="pyf-secs" data-sap-tab-panel="historial" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Historial">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Historial</span><span class="pyf-sec__meta">Desde Auditoría</span></div>
        @if (count($history))
            <ol class="pyf-tl">
                @foreach ($history as $i => $e)
                    <li class="pyf-tl__i"><span class="pyf-tl__dot" style="background: {{ $i === 0 ? '#f97316' : '#9ca3af' }};"></span>
                        <span class="pyf-tl__when">{{ $e['when'] }}</span><span class="pyf-tl__who">{{ $e['who'] }}</span><span class="pyf-tl__what">{{ $e['what'] }}</span></li>
                @endforeach
            </ol>
        @else
            <p class="pyf-empty">{{ $isCreate ? 'El historial empieza al guardar.' : 'Sin movimientos.' }}</p>
        @endif
    </section>
</div>
