{{-- Pestaña 5 · Especificaciones (nombre/valor/unidad) y documentación técnica (6 espacios). --}}
<section class="sapf-panel" data-sap-tab-panel="especificaciones" id="sapfPanelEspecificaciones" hidden>
    <div class="sapf-card has-bar" id="fld-spec_key" data-field="spec_key" data-tab="especificaciones">
        <div class="sapf-card-bar">
            <span class="sapf-card-titles">
                <h2 class="sapf-card-title">Especificaciones técnicas</h2>
                <span class="sapf-card-sub">{{ $categoryPath ? 'Categoría «' . $categoryPath . '»' : 'Elige la categoría en Información básica para cargar su plantilla' }} · <span id="sapfSpecCount">{{ count($specs) }}</span> campos</span>
            </span>
            <span class="sapf-spec-tools">
                @if (!empty($hasSpecTemplates))
                    <button type="button" class="sapf-btn is-sm" id="sapfSpecTemplate" @if(empty($specTemplates)) hidden @endif>Aplicar plantilla de la categoría</button>
                @endif
                <button type="button" class="sapf-btn is-sm" id="sapfSpecAdd">+ Agregar campo</button>
            </span>
        </div>
        <table class="sapf-table sapf-specs">
            <thead><tr><th>Campo</th><th>Valor</th><th>Unidad</th><th></th></tr></thead>
            <tbody id="sapfSpecs">
            @foreach ($specs as $spec)
                <tr class="sapf-spec">
                    <td><input type="text" name="spec_key[]" value="{{ $spec['key'] ?? '' }}" placeholder="Ej. Potencia" data-track></td>
                    <td><input type="text" class="sapf-spec-value" value="{{ $spec['value'] ?? '' }}" placeholder="Ej. 20" data-track></td>
                    <td><input type="text" class="sapf-spec-unit" value="" placeholder="HP" data-track></td>
                    <td><button type="button" class="sapf-link is-danger" data-spec-remove>Quitar</button></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="sapf-help sapf-pad" id="sapfSpecEmpty" @if (count($specs)) hidden @endif>Sin especificaciones.</p>
        <p class="sapf-card-foot">La unidad se guarda junto al valor (ej. «20 HP»).
            @if (!empty($hasSpecTemplates))
                @php
                    $tplCount = count($specTemplates ?? []);
                    $tplReq = collect($specTemplates ?? [])->where('required', true)->pluck('name');
                    $tplText = $tplCount
                        ? 'La categoría tiene plantilla: ' . $tplCount . ($tplCount === 1 ? ' campo' : ' campos') . ($tplReq->count() ? ', obligatorios: ' . $tplReq->implode(', ') . ' (solo aviso)' : '') . '.'
                        : 'La categoría no tiene plantilla de especificaciones.';
                @endphp
                <span id="sapfSpecTplInfo">{{ $tplText }}</span>
                @if (\Illuminate\Support\Facades\Route::has('admin.products-v2.spec-templates') && auth()->user()?->hasPermission('categories', 'edit'))
                    <a class="sapf-link" href="{{ route('admin.products-v2.spec-templates', $product->category_id ? ['categoria' => $product->category_id] : []) }}" target="_blank" rel="noopener">Administrar plantillas</a>
                @endif
            @endif
        </p>
    </div>

    <div class="sapf-card has-bar" id="fld-docs" data-field="docs" data-tab="especificaciones">
        <div class="sapf-card-bar">
            <h2 class="sapf-card-title">Documentación técnica · <span id="sapfDocCount">{{ $product->documents->count() }}</span> de 6</h2>
            <span class="sapf-card-note" title="El «Documento adicional» acepta también Word. Subir uno nuevo reemplaza el anterior.">Opcional · PDF de hasta 5 MB</span>
        </div>
        <ul class="sapf-docs">
            @foreach ($documentSlots as $field => [$type, $label, $accept])
                @php $doc = $product->documents->firstWhere('type', $type); @endphp
                @php $docBroken = $doc && $doc->fileMissing(); @endphp
                <li class="sapf-doc {{ $doc ? 'has-doc' : '' }} {{ $docBroken ? 'is-broken' : '' }}" id="fld-{{ $field }}" data-field="{{ $field }}" data-tab="especificaciones">
                    <span class="sapf-doc-ico" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/></svg></span>
                    <span class="sapf-doc-txt"><span class="sapf-doc-label">{{ $label }}</span>
                    <span class="sapf-doc-file" data-doc-name>
                        @if ($docBroken)
                            <span class="sapf-doc-broken" title="El archivo ya no está en el servidor ({{ $doc->path }})">⚠ PDF roto: {{ $doc->original_name ?: 'documento' }} · vuelve a subirlo o quítalo</span>
                        @elseif ($doc)
                            <a href="{{ $doc->url }}" target="_blank" rel="noopener">{{ $doc->original_name ?: 'Ver documento' }}</a>
                        @else
                            <span class="sapf-muted">Sin archivo</span>
                        @endif
                    </span></span>
                    <label class="sapf-btn sapf-doc-pick">
                        {{ $doc ? 'Reemplazar' : 'Subir PDF' }}
                        <input type="file" name="{{ $field }}" accept="{{ $accept }}" hidden data-doc-input>
                    </label>
                    {{-- Una ficha técnica puede estar en N productos: liga el mismo archivo de otro producto. --}}
                    <button type="button" class="sapf-btn sapf-doc-reuse" data-doc-existing title="Elegir un documento que ya está en otro producto (F4)">Usar existente</button>
                    <input type="hidden" name="doc_existing[{{ $field }}]" value="" data-doc-existing-id>
                    <button type="button" class="sapf-btn is-danger-outline" data-doc-clear hidden>Quitar</button>
                    {{-- Quita el documento guardado (roto o no) al momento: borra el renglón y el archivo si nadie más lo usa. --}}
                    @if ($doc && ($canEdit ?? false) && ! ($isCreate ?? false))
                        <button type="button" class="sapf-btn is-danger-outline sapf-doc-remove" data-doc-remove
                            data-url="{{ route('admin.products-v2.documents.destroy', ['id' => $product->id, 'doc' => $doc->id]) }}"
                            data-doc-label="{{ $label }}" data-doc-file="{{ $doc->original_name ?: basename((string) $doc->path) }}"
                            title="Quitar este documento del producto">Quitar</button>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
</section>
