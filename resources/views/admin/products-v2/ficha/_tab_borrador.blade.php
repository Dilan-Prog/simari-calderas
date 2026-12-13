{{-- Pestaña 7 · Borrador. Crear: guardar como borrador (inactivo). Editar/Ver: cambios sin guardar de esta sesión.
     El borrador como versión aparte (sin tocar lo publicado) es de la fase 6. --}}
<section class="sapf-panel" data-sap-tab-panel="borrador" id="sapfPanelBorrador" hidden>
    @if ($isCreate)
        <div class="sapf-card sapf-draftcard">
            <h2 class="sapf-card-title">Guardar como borrador</h2>
            <dl class="sapf-draft-facts">
                <div><dt>Exige</dt><dd>Lo mínimo para crearlo: nombre, marca, categoría y precio. El SKU ya está asignado.</dd></div>
                <div><dt>En la tienda</dt><dd>No se muestra: se guarda inactivo.</dd></div>
                <div><dt>Después</dt><dd>Lo terminas desde la ficha y lo activas en Organización › Activo.</dd></div>
            </dl>
            <button type="button" class="sapf-btn" data-sap-run="save-draft">Guardar como borrador</button>
        </div>
    @else
        <div class="sapf-card">
            <div class="sapf-card-head">
                <h2 class="sapf-card-title">Cambios sin guardar · <span id="sapfDiffCount">0</span> campos</h2>
            </div>
            <table class="sapf-table" id="sapfDiffTable">
                <thead><tr><th>Campo</th><th>Guardado</th><th>Ahora</th><th>Pestaña</th></tr></thead>
                <tbody></tbody>
            </table>
            <p class="sapf-help" id="sapfDiffEmpty">Sin cambios sin guardar. Al editar, aquí ves qué cambió antes de guardar.</p>
            @if (!$product->is_active)
                <p class="sapf-note">Este producto está en <strong>Borrador</strong> (inactivo). Actívalo en Organización › Activo para publicarlo.</p>
            @endif
        </div>
    @endif
</section>
