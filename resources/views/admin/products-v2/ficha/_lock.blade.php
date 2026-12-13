{{-- Bloqueo de edición (fase 6). Aviso en Solo ver y diálogo al intentar Editar; products-ficha.js los anima
     (sondeo «Avisarme cuando termine», «Editar ahora», «Tomar el control» para administradores). --}}
@php $lk = $lock ?? null; @endphp
<div class="sapf-lock {{ $lk ? '' : 'is-free' }}" id="sapfLockBanner" role="status" @unless($lk) hidden @endunless>
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path data-lock-icon d="M5 11h14a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2ZM7 11V7a5 5 0 0 1 10 0v4"></path>
    </svg>
    <span class="sapf-lock-text">
        <b data-lock-title>@if($lk){{ $lk['by'] }} está editando este producto desde las {{ $lk['since'] }}.@endif</b>
        <span data-lock-sub>@if($lk)Estás en Solo ver para no pisar sus cambios.@if($lk['tab']) Pestaña que tiene abierta: {{ $lk['tab'] }}.@endif @endif</span>
    </span>
    @if ($canEdit)
        <button type="button" class="sapf-btn" data-lock-notify>Avisarme cuando termine</button>
        <span class="sapf-lock-wait" data-lock-waiting hidden>Te avisaremos</span>
        <a class="sapf-btn is-primary" data-lock-edit-now href="{{ $product->id ? route('admin.products-v2.show', ['id' => $product->id, 'modo' => 'editar']) : '#' }}" hidden>Editar ahora</a>
        @if (!empty($isAdmin))
            <button type="button" class="sapf-link" data-lock-takeover>Tomar el control</button>
        @endif
    @endif
</div>

@if ($lk && !empty($lockRequestedEdit))
    <div class="sapf-modal-backdrop" id="sapfLockDialog">
        <section class="sapf-modal" role="alertdialog" aria-modal="true" aria-labelledby="sapfLockDlgT" aria-describedby="sapfLockDlgD">
            <header class="sapf-modal-head">
                <span class="sapf-modal-icon is-info" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 11h14a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2ZM7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                </span>
                <h2 id="sapfLockDlgT">Este producto está en edición</h2>
            </header>
            <div class="sapf-modal-body">
                <p id="sapfLockDlgD"><b>{{ $lk['by'] }} está editando este producto desde las {{ $lk['since'] }}.</b>
                    Para no sobrescribir su trabajo, puedes abrirlo en Solo ver hasta que guarde o salga.</p>
                <dl class="sapf-modal-facts">
                    @if ($lk['tab'])<div><dt>Pestaña que tiene abierta</dt><dd>{{ $lk['tab'] }}</dd></div>@endif
                    <div><dt>Última actividad</dt><dd>{{ $lk['activity'] }}</dd></div>
                    <div><dt>El bloqueo se libera solo</dt><dd>tras {{ $lk['idle_minutes'] }} min sin actividad</dd></div>
                </dl>
            </div>
            <footer class="sapf-modal-foot">
                @if (!empty($isAdmin))
                    <button type="button" class="sapf-link" data-lock-takeover>Tomar el control</button>
                @endif
                <span class="sapf-spacer"></span>
                <button type="button" class="sapf-btn" data-lock-notify>Avisarme cuando termine</button>
                <button type="button" class="sapf-btn is-primary" data-lock-view autofocus><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>Solo ver</button>
            </footer>
        </section>
    </div>
@endif
