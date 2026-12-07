@extends('admin.layouts.master')
@section('title', ($c['mode'] === 'forward' ? 'Reenviar' : (in_array($c['mode'], ['reply', 'reply_all'], true) ? 'Responder' : 'Nuevo correo')) . ' - Gestión de correos')
@push('styles')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('vendor/quill/quill.snow.css') }}">
    @vite(['resources/css/admin/pages/erp-core.css'])
    @include('admin.emails.partials._styles')
@endpush
@section('content')
    @php
        $U = \App\Http\Controllers\Backend\Mail\Support\MailUi::class;
        $title = match ($c['mode']) { 'reply' => 'Responder', 'reply_all' => 'Responder a todos', 'forward' => 'Reenviar', default => $c['draft_id'] ? 'Borrador' : 'Nuevo correo' };
        $chip = fn ($r) => trim((string) ($r['name'] ?? '')) !== '' ? $r['name'] . ' <' . $r['email'] . '>' : $r['email'];
        $canQuotes = auth()->user()->hasPermission('quotes');
        $hasQuoteSource = $c['quote_source_id'] && in_array($c['mode'], ['reply', 'reply_all', 'forward'], true);
    @endphp
    <div class="mx-shell" data-mx-compose-page
         data-contacts="{{ route('admin.emails.contacts') }}" data-party="{{ route('admin.emails.compose.party') }}"
         data-template="{{ route('admin.emails.compose.template') }}" data-quotes="{{ route('admin.emails.compose.quotes') }}"
         data-draft-save="{{ route('admin.emails.drafts.save') }}" data-draft-discard="{{ url('admin/correos/borradores') }}"
         data-send="{{ route('admin.emails.send') }}" data-back="{{ $backUrl }}" data-max="{{ $maxBytes }}">
        <header class="mx-top">
            <a class="mx-icbtn" href="{{ $backUrl }}" data-mx-cback title="Volver a la bandeja">{!! $U::icon('back') !!}<span class="mx-sr">Volver</span></a>
            <h1 class="mx-title">{{ $title }}</h1>
            <span class="mx-cstatus" data-mx-dstatus role="status" aria-live="polite"></span>
            <div class="mx-cbar">
                <button type="button" class="erp-btn" data-mx-discard title="Descartar">{!! $U::icon('trash') !!}<span>Descartar</span></button>
                <button type="button" class="erp-btn" data-mx-savedraft title="Guardar borrador">{!! $U::icon('drafts') !!}<span>Guardar borrador</span></button>
                <button type="button" class="erp-btn erp-btn--primary" data-mx-send title="Enviar (Ctrl+Enter)">{!! $U::icon('sent') !!}<span>Enviar</span></button>
            </div>
        </header>

        <div class="mx-compose">
            <form class="mx-cform" data-mx-cform novalidate onsubmit="return false">
                <input type="hidden" name="draft_id" value="{{ $c['draft_id'] }}">
                <input type="hidden" name="in_reply_to_message_id" value="{{ $c['in_reply_to_message_id'] }}">
                <input type="hidden" name="forward_of_message_id" value="{{ $c['forward_of_message_id'] }}">
                <input type="hidden" name="thread_id" value="{{ $c['thread_id'] }}">

                <div class="mx-crow">
                    <span class="mx-clabel">De</span>
                    <div class="mx-cval" style="padding-top:7px; font-size:13.5px; color: var(--erp-ink)">{{ $from }}</div>
                </div>
                @foreach (['to' => 'Para', 'cc' => 'CC', 'bcc' => 'CCO'] as $field => $label)
                    <div class="mx-crow" data-mx-rrow="{{ $field }}" @if ($field !== 'to' && empty($c[$field])) hidden @endif>
                        <label class="mx-clabel" for="mx-r-{{ $field }}">{{ $label }}</label>
                        <div class="mx-cval">
                            <div class="mx-recips" data-mx-recips="{{ $field }}">
                                @foreach ($c[$field] as $r)
                                    <span class="mx-rchip" data-email="{{ $r['email'] }}"><span title="{{ $r['email'] }}">{{ trim((string) $r['name']) !== '' ? $r['name'] : $r['email'] }}</span><input type="hidden" name="{{ $field }}[]" value="{{ $chip($r) }}"><button type="button" aria-label="Quitar {{ $r['email'] }}">{!! $U::icon('x') !!}</button></span>
                                @endforeach
                                <input type="text" id="mx-r-{{ $field }}" autocomplete="off" inputmode="email" aria-label="{{ $label }}" placeholder="{{ $field === 'to' ? 'Nombre, empresa o correo' : '' }}">
                            </div>
                            <p class="mx-err" data-mx-err="{{ $field }}" hidden></p>
                        </div>
                        @if ($field === 'to')
                            <div class="mx-crow-tools">
                                <button type="button" data-mx-show="cc" @if (! empty($c['cc'])) hidden @endif>CC</button>
                                <button type="button" data-mx-show="bcc" @if (! empty($c['bcc'])) hidden @endif>CCO</button>
                            </div>
                        @endif
                    </div>
                @endforeach
                <div class="mx-crow">
                    <label class="mx-clabel" for="mx-subject">Asunto</label>
                    <div class="mx-cval">
                        <input class="mx-subj-input" id="mx-subject" name="subject" value="{{ $c['subject'] }}" maxlength="500" autocomplete="off">
                        <p class="mx-err" data-mx-err="subject" hidden></p>
                    </div>
                </div>

                <div class="mx-ctools">
                    @if ($templates->count())
                        <select data-mx-template aria-label="Plantilla">
                            <option value="">Plantilla…</option>
                            @foreach ($templates as $tpl)<option value="{{ $tpl->id }}">{{ $tpl->name }}</option>@endforeach
                        </select>
                    @endif
                    <details class="mx-dd" data-mx-insert>
                        <summary class="mx-icbtn" title="Insertar datos del cliente en el texto">{!! $U::icon('user') !!} Insertar datos</summary>
                        <div class="mx-dd-menu" data-mx-insert-menu><span class="mx-dd-h">Elige primero un cliente, proveedor o prospecto</span></div>
                    </details>
                    <label class="mx-icbtn" style="cursor:pointer">{!! $U::icon('clip') !!} Adjuntar archivo<input type="file" multiple hidden data-mx-files></label>
                    @if ($canQuotes)
                        <details class="mx-dd" data-mx-quotes-dd>
                            <summary class="mx-icbtn">{!! $U::icon('file') !!} Adjuntar cotización</summary>
                            <div class="mx-dd-menu" style="min-width:280px">
                                <input type="search" data-mx-quote-q placeholder="Buscar folio…" style="width:100%;height:32px;border:1px solid var(--erp-line);border-radius:7px;padding:0 8px;font:inherit;font-size:13px;margin-bottom:4px" aria-label="Buscar cotización">
                                <div data-mx-quote-list><span class="mx-dd-h">Cotizaciones del cliente elegido</span></div>
                            </div>
                        </details>
                    @endif
                </div>

                <div class="mx-editor-wrap"><div data-mx-editor></div></div>
                <template data-mx-initial>{!! $c['html'] !!}</template>
                <p class="mx-err" data-mx-err="html" hidden></p>

                <div class="mx-files" data-mx-filelist>
                    @foreach ($c['keep'] as $k)
                        <span class="mx-file" data-keep="{{ $k['id'] }}" data-size="{{ $k['size'] }}">{!! $U::icon('clip') !!}<span title="{{ $k['filename'] }}">{{ $k['filename'] }}</span><small>{{ $U::size($k['size']) }}</small><input type="hidden" name="keep_attachment_ids[]" value="{{ $k['id'] }}"><button type="button" aria-label="Quitar {{ $k['filename'] }}">{!! $U::icon('x') !!}</button></span>
                    @endforeach
                </div>
                <p class="mx-total" data-mx-total></p>
                <p class="mx-err" data-mx-err="attachments" hidden></p>
                <p class="mx-err" data-mx-err="quote_ids" hidden></p>
                <p class="mx-err" data-mx-err="keep_attachment_ids" hidden></p>

                @if ($signature !== '')
                    <div class="mx-sig">
                        <div class="mx-sig-h">Firma (se agrega al enviar)</div>
                        <iframe class="mx-frame" sandbox="allow-same-origin" srcdoc="{{ '<base target="_blank"><style>body{margin:6px;font:13px/1.45 Arial,sans-serif;color:#333}img{max-width:100%}</style>' . $signature }}" data-mx-fit title="Firma"></iframe>
                    </div>
                @endif

                @if ($c['quoted_html'] !== '')
                    <div class="mx-quote" data-mx-quote>
                        <div class="mx-quote-h">Mensaje original <button type="button" data-mx-quote-remove>Quitar texto citado</button></div>
                        <textarea name="quoted_html" hidden>{{ $c['quoted_html'] }}</textarea>
                        <input type="hidden" name="include_quote" value="1">
                        <iframe class="mx-frame" sandbox="allow-same-origin" srcdoc="{{ '<style>body{margin:6px;font:13px/1.45 Arial,sans-serif;color:#333}img{max-width:100%}</style>' . \App\Http\Controllers\Backend\Mail\Support\MailBodyRenderer::sanitize($c['quoted_html'], false) }}" data-mx-fit title="Mensaje original"></iframe>
                    </div>
                @elseif ($hasQuoteSource)
                    <div class="mx-quote" data-mx-quote>
                        <div class="mx-quote-h">
                            <label style="display:inline-flex;gap:6px;align-items:center;cursor:pointer;text-transform:none;letter-spacing:0;font-size:12.5px;color:var(--erp-text)">
                                <input type="hidden" name="include_quote" value="0">
                                <input type="checkbox" name="include_quote" value="1" checked data-mx-include-quote> Incluir el mensaje original {{ $c['mode'] === 'forward' ? 'reenviado' : 'citado' }}
                            </label>
                        </div>
                        <iframe class="mx-frame" sandbox="allow-same-origin" src="{{ route('admin.emails.messages.body', $c['quote_source_id']) }}" data-mx-fit title="Mensaje original"></iframe>
                    </div>
                @endif
            </form>

            <aside class="mx-compose-side">
                <div class="mx-card" data-mx-partycard @if (! $c['party']) hidden @endif></div>
                <div class="mx-card">
                    <h3>Cliente, proveedor o prospecto</h3>
                    <div class="mx-link-search" data-mx-partypick>
                        <input type="search" placeholder="Buscar para insertar sus datos…" autocomplete="off" aria-label="Buscar cliente, proveedor o prospecto">
                    </div>
                    <p class="mx-note">Al elegir un destinatario registrado se muestra aquí su ficha; sus datos se pueden insertar en el texto y en las plantillas.</p>
                </div>
            </aside>
        </div>
    </div>
    <script type="application/json" data-mx-party-initial>@json($c['party'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)</script>
@endsection
@push('scripts')
    <script src="{{ asset('vendor/quill/quill.js') }}"></script>
    @include('admin.emails.partials._compose_scripts')
@endpush
