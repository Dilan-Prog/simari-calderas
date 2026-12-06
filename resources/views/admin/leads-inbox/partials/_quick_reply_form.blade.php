{{-- Formulario de una respuesta rapida (nueva o existente). Vars: $reply (null = nueva), $channels, $canEdit, $useOld. --}}
@php
    $key = $reply ? (string) $reply->id : 'new';
    $val = fn (string $f, $default) => $useOld ? old($f, $default) : $default;
    $chosen = $useOld ? (array) old('channels', []) : ($reply ? (array) $reply->channels : array_keys($channels));
    $active = $useOld ? (bool) old('is_active') : ($reply ? $reply->is_active : true);
@endphp
<form method="POST" class="qr-form"
      action="{{ $reply ? route('admin.leads-inbox.quick-replies.update', $reply) : route('admin.leads-inbox.quick-replies.store') }}">
    @csrf
    @if ($reply) @method('PUT') @endif
    <input type="hidden" name="_qr" value="{{ $key }}">

    <div class="qr-side">
        <label class="qr-f">Nombre del botón
            <input class="erp-input" type="text" name="name" maxlength="60" required value="{{ $val('name', $reply->name ?? '') }}" placeholder="Ej. Saludo" @disabled(! $canEdit)>
        </label>
        @if ($useOld) @error('name')<p class="qr-err">{{ $message }}</p>@enderror @endif
        <div class="qr-row">
            <label class="qr-f">Orden
                <input class="erp-input" type="number" name="sort_order" min="0" max="100000" value="{{ $val('sort_order', $reply->sort_order ?? '') }}" placeholder="Auto" @disabled(! $canEdit)>
            </label>
            <label class="qr-active"><input type="checkbox" name="is_active" value="1" @checked($active) @disabled(! $canEdit)> Activa</label>
        </div>
    </div>

    <div class="qr-side">
        <label class="qr-f">Mensaje
            <textarea class="erp-input" name="body" maxlength="4000" required placeholder="Hola {nombre}, gracias por escribir…" @disabled(! $canEdit)>{{ $val('body', $reply->body ?? '') }}</textarea>
        </label>
        @if ($useOld) @error('body')<p class="qr-err">{{ $message }}</p>@enderror @endif
        <div>
            <div class="qr-ch-title">Activa en</div>
            <div class="qr-ch">
                @foreach ($channels as $ck => $cl)
                    <label><input type="checkbox" name="channels[]" value="{{ $ck }}" @checked(in_array($ck, $chosen, true)) @disabled(! $canEdit)> {{ $cl }}</label>
                @endforeach
            </div>
            @if ($useOld) @error('channels')<p class="qr-err">{{ $message }}</p>@enderror @endif
        </div>
    </div>

    <div class="qr-foot">
        <span class="qr-preview">@if ($reply)<b>{{ $reply->name }}</b>{{ collect((array) $reply->channels)->map(fn ($c) => $channels[$c] ?? $c)->implode(' · ') }}@endif</span>
        @if ($canEdit)
            <span class="qr-row">
                @if ($reply)
                    <details class="qr-del">
                        <summary class="erp-btn erp-btn--sm">Eliminar</summary>
                        <span class="qr-del-pop">¿Eliminar «{{ $reply->name }}»? <button class="erp-btn erp-btn--sm qr-del-yes" type="submit" form="qr-del-{{ $reply->id }}">Sí, eliminar</button></span>
                    </details>
                @endif
                <button class="erp-btn erp-btn--primary erp-btn--sm" type="submit">{{ $reply ? 'Guardar' : 'Crear respuesta' }}</button>
            </span>
        @endif
    </div>
</form>
@if ($reply && $canEdit)
    <form method="POST" id="qr-del-{{ $reply->id }}" action="{{ route('admin.leads-inbox.quick-replies.destroy', $reply) }}" hidden>
        @csrf @method('DELETE')
    </form>
@endif
