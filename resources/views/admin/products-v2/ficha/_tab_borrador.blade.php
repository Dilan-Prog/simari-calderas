{{-- Pestaña 7 · Borrador.
     Crear: «Guardar como borrador» = producto inactivo (is_active = 0).
     Editar/Ver de un producto existente: borrador como versión aparte (fase 6) — se guarda sin tocar lo
     publicado y se publica de una vez. Debajo, los cambios sin guardar de esta sesión. --}}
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
        @php $dr = $draft ?? null; @endphp
        <div class="sapf-card" id="sapfDraftCard" data-has-draft="{{ $dr ? '1' : '0' }}">
            <div class="sapf-card-head">
                <span>
                    <h2 class="sapf-card-title" id="sapfDraftTitle">
                        @if ($dr)
                            Cambios en borrador · {{ count($dr['rows']) }} {{ count($dr['rows']) === 1 ? 'campo' : 'campos' }}
                        @else
                            Sin cambios en borrador
                        @endif
                    </h2>
                    <span class="sapf-help" id="sapfDraftSub">
                        @if ($dr)
                            Guardado por {{ $dr['by'] ?: 'ti' }} el {{ $dr['at'] }}. Lo publicado no cambia hasta que lo publiques.
                        @else
                            «Guardar borrador» guarda tus cambios aparte, sin tocar lo publicado, para publicarlos todos juntos después.
                        @endif
                    </span>
                </span>
                @if ($canEdit)
                    <span class="sapf-draft-actions" id="sapfDraftActions" @unless($dr) hidden @endunless>
                        <button type="button" class="sapf-btn is-danger-outline" data-draft-discard>Descartar borrador</button>
                        <button type="button" class="sapf-btn is-primary" data-draft-publish>Publicar borrador</button>
                    </span>
                @endif
            </div>
            @if ($dr && $dr['stale'])
                <p class="sapf-note is-warn" id="sapfDraftStale">Lo publicado cambió después de que guardaste este borrador. Al publicar no se pisa nada: ábrelo en Editar y revisa primero.</p>
            @endif
            <table class="sapf-table" id="sapfDraftTable" @unless($dr && count($dr['rows'])) hidden @endunless>
                <thead><tr><th>Campo</th><th>Publicado</th><th>En borrador</th><th>Pestaña</th><th>Quién</th></tr></thead>
                <tbody>
                @foreach (($dr['rows'] ?? []) as $row)
                    <tr>
                        <td>{{ $row['label'] }}</td>
                        <td class="sapf-muted" title="{{ $row['published'] }}">{{ $row['published'] }}</td>
                        <td title="{{ $row['draft'] }}">{{ $row['draft'] }}</td>
                        <td><button type="button" class="sapf-link" data-go-tab="{{ $row['tab'] }}">{{ $tabs[$row['tab']] ?? $row['tab'] }} →</button></td>
                        <td>{{ $dr['by'] }} · {{ $dr['at_time'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @if ($dr && !count($dr['rows']))
                <p class="sapf-help">El borrador no tiene cambios en los campos que se comparan aquí (pueden ser bloques de texto o preguntas frecuentes). Ábrelo en Editar para revisarlo.</p>
            @endif
            <p class="sapf-help">El borrador no guarda imágenes ni documentos nuevos: esos se suben al guardar.</p>
        </div>

        <div class="sapf-card" @if ($isView) hidden @endif>
            <div class="sapf-card-head">
                <h2 class="sapf-card-title">Cambios sin guardar · <span id="sapfDiffCount">0</span> campos</h2>
            </div>
            <table class="sapf-table" id="sapfDiffTable">
                <thead><tr><th>Campo</th><th>Guardado</th><th>Ahora</th><th>Pestaña</th></tr></thead>
                <tbody></tbody>
            </table>
            <p class="sapf-help" id="sapfDiffEmpty">Sin cambios sin guardar. Al editar, aquí ves qué cambió antes de guardar.</p>
        </div>
        @if (!$product->is_active)
            <p class="sapf-note">Este producto está <strong>inactivo</strong>. Actívalo en Organización › Activo para publicarlo en la tienda.</p>
        @endif
    @endif
</section>
