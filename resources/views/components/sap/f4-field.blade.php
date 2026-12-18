@props([
    'name',
    'label' => null,
    'entity',
    'value' => null,        // id, o arreglo de ids si es múltiple
    'display' => null,      // texto, o arreglo [['id'=>..,'label'=>..]] si es múltiple
    'multi' => false,
    'required' => false,
    'placeholder' => 'Sin elegir',
    'clearLabel' => null,
    'params' => [],
    'help' => null,
    'title' => null,
    'allowCreate' => false,
    'disabled' => false,
    'maxChips' => 5,
    'fixedChip' => null,    // chip fijo al inicio (p. ej. «Principal: Bombas»)
    'id' => null,
    'rowMeta' => null,      // datos extra de la fila elegida (dot, description) para el campo «rico»
    'default' => null,      // id predeterminado: muestra el chip «Predeterminado»
    'url' => null,          // endpoint F4 propio (otro módulo); por omisión admin.products-v2.f4
])
@php
    /*
     * Campo con ayuda F4 («lupa»): solo lectura, abre con F4, Alt+↓, doble clic
     * o el botón; Supr/Retroceso limpia. Hidden input(s) con el valor real.
     */
    $fieldId = $id ?: 'fld-' . preg_replace('/[^a-z0-9_-]/i', '-', $name);
    if ($multi) {
        $rows = collect($display ?: [])->map(fn ($r) => ['id' => (string) ($r['id'] ?? ''), 'label' => (string) ($r['label'] ?? ($r['id'] ?? ''))])->values()->all();
    } else {
        $rows = ($value !== null && $value !== '') ? [array_merge(['id' => (string) $value, 'label' => (string) ($display ?? $value)], array_intersect_key((array) $rowMeta, ['dot' => 1, 'description' => 1]))] : [];
    }
    // url: ayuda de valores de otro módulo (p. ej. Clientes v2); por omisión la de Productos v2.
    $url = $url ?: (\Illuminate\Support\Facades\Route::has('admin.products-v2.f4') ? route('admin.products-v2.f4', $entity) : null);
    $visibleChips = array_slice($rows, 0, (int) $maxChips);
@endphp
<div {{ $attributes->merge(['class' => 'sap-field sap-f4' . ($disabled ? ' sap-f4--disabled' : '')]) }}
     id="{{ $fieldId }}"
     data-sap-f4
     data-name="{{ $name }}"
     data-entity="{{ $entity }}"
     data-label="{{ $label }}"
     @if ($title) data-title="{{ $title }}" @endif
     @if ($url) data-url="{{ $url }}" @endif
     data-multi="{{ $multi ? '1' : '0' }}"
     data-allow-create="{{ $allowCreate ? '1' : '0' }}"
     data-max-chips="{{ (int) $maxChips }}"
     data-placeholder="{{ $placeholder }}"
     @if ($default !== null) data-default="{{ $default }}" @endif
     @if ($clearLabel) data-clear-label="{{ $clearLabel }}" @endif
     @if ($fixedChip) data-fixed-chip="{{ $fixedChip }}" @endif
     data-params='@json((object) $params)'
     data-sap-f4-rows='@json($rows)'>
    @if ($label)
        <label class="sap-label" for="{{ $fieldId }}-input">{{ $label }}@if ($required)<span class="sap-label__req" aria-hidden="true">*</span>@endif</label>
    @endif
    <div class="sap-f4__control @if (! $multi && ! empty($rows[0]) && (! empty($rows[0]['dot']) || ! empty($rows[0]['description']))) is-rich @endif">
        @if ($multi)
            <div class="sap-f4__chips" data-f4-chips tabindex="0" id="{{ $fieldId }}-input" role="listbox" aria-label="{{ $label }}">
                @if ($fixedChip)<span class="sap-chip sap-chip--fixed"><span class="sap-chip__label">{{ $fixedChip }}</span></span>@endif
                @forelse ($visibleChips as $r)
                    <span class="sap-chip" data-id="{{ $r['id'] }}"><span class="sap-chip__label" title="{{ $r['label'] }}">{{ $r['label'] }}</span>@unless ($disabled)<button type="button" class="sap-chip__x" aria-label="Quitar {{ $r['label'] }}" data-f4-remove="{{ $r['id'] }}">×</button>@endunless</span>
                @empty
                    @unless ($fixedChip)<span class="sap-f4__placeholder" style="color:var(--sap-text-faint)">{{ $placeholder }}</span>@endunless
                @endforelse
                @if (count($rows) > (int) $maxChips)<span class="sap-chip sap-chip--more">+{{ count($rows) - (int) $maxChips }}</span>@endif
            </div>
        @else
            <input type="text" class="sap-f4__display" id="{{ $fieldId }}-input" data-f4-display readonly
                   value="{{ $rows[0]['label'] ?? '' }}" placeholder="{{ $placeholder }}"
                   @if ($required) aria-required="true" @endif
                   aria-label="{{ $label }}" autocomplete="off">
            @php $r0 = $rows[0] ?? null; $rich = $r0 && (! empty($r0['dot']) || ! empty($r0['description'])); @endphp
            {{-- Vista «rica» (punto de color · nombre · descripción · Predeterminado); el input sigue debajo para el foco y el teclado. --}}
            <span class="sap-f4__rich" data-f4-rich aria-hidden="true" @unless ($rich) hidden @endunless>@if ($rich)@if (! empty($r0['dot']))<span class="sap-f4__dot" style="background: {{ $r0['dot'] }}"></span>@endif<span class="sap-f4__rlabel">{{ $r0['label'] }}</span>@if (! empty($r0['description']))<span class="sap-f4__rdesc">{{ $r0['description'] }}</span>@endif @if ($default !== null && (string) $default === (string) $r0['id'])<span class="sap-f4__rdef">Predeterminado</span>@endif @endif</span>
        @endif
        <button type="button" class="sap-f4__btn" data-f4-open title="Ayuda para entrada (F4)" aria-label="Abrir ayuda de {{ $label }}" @if ($disabled) disabled @endif>
            <x-sap.icon name="lupa" class="" />
        </button>
    </div>
    <div data-f4-hidden hidden>
        @if ($multi)
            @foreach ($rows as $r)<input type="hidden" name="{{ $name }}[]" value="{{ $r['id'] }}">@endforeach
            @if (! count($rows))<input type="hidden" name="{{ $name }}_present" value="1">@endif
        @else
            <input type="hidden" name="{{ $name }}" value="{{ $rows[0]['id'] ?? '' }}">
        @endif
    </div>
    @if ($help)<div class="sap-help" data-sap-help>{{ $help }}</div>@endif
    {{ $slot ?? '' }}
</div>
