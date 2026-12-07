{{-- Panel derecho: lectura de la conversación (cada mensaje en un iframe aislado) + ficha del cliente/proveedor. --}}
@if (! $selected)
    <div class="mx-reader-empty">
        <x-erp.empty title="Selecciona una conversación" text="Elige un correo de la lista para leerlo, responder o clasificarlo." />
    </div>
@else
    @php
        $R = \App\Http\Controllers\Backend\Mail\Support\MailBodyRenderer::class;
        $isTrash = $mq->isTrashContext($ctx);
        $own = strtolower($account->email);
        $lastReal = $messages->where('is_draft', false)->last() ?? $messages->last();
        $backList = $mxUrl([], ['thread']);
        $here = url()->full();
        $selLabelIds = $selected->labels->pluck('id')->all();
        $starred = $selected->is_starred || $messages->contains('is_starred', true);
        // Remitente externo más reciente (para «Crear cliente / lead» y la búsqueda de ficha).
        $ext = $messages->reverse()->first(fn ($m) => strtolower((string) $m->from_email) !== $own);
        $extEmail = $ext?->from_email ?: ($lastReal?->to[0]['email'] ?? null);
        $extName = $ext ? $U::who($ext->from_name, null) : ($lastReal?->to[0]['name'] ?? '');
        $moveTargets = collect($tree)->filter(fn ($r) => $r['folder']->is_selectable && $r['folder']->role !== 'drafts');
    @endphp
    <div class="mx-reader-scroll" data-mx-thread="{{ $selected->id }}">
        <div class="mx-rhead">
            <a class="mx-back" href="{{ $backList }}" data-mx-nav>{!! $U::icon('back') !!} {{ $ctx['title'] }}</a>
            <h2 class="mx-subject">{{ $selected->subject ?: ($lastReal?->subject ?: '(sin asunto)') }}</h2>

            <div class="mx-actions">
                @if ($can['create'] && $lastReal)
                    <a class="mx-icbtn" href="{{ route('admin.emails.compose', ['mode' => 'reply', 'message' => $lastReal->id, 'back' => $here]) }}" title="Responder">{!! $U::icon('reply') !!}<span>Responder</span></a>
                    <a class="mx-icbtn" href="{{ route('admin.emails.compose', ['mode' => 'reply_all', 'message' => $lastReal->id, 'back' => $here]) }}" title="Responder a todos">{!! $U::icon('replyall') !!}<span>Responder a todos</span></a>
                    <a class="mx-icbtn" href="{{ route('admin.emails.compose', ['mode' => 'forward', 'message' => $lastReal->id, 'back' => $here]) }}" title="Reenviar">{!! $U::icon('forward') !!}<span>Reenviar</span></a>
                @endif
                @if ($can['edit'])
                    @if ($isTrash)
                        <button type="button" class="mx-icbtn" data-mx-one="restore" title="Restaurar">{!! $U::icon('restore') !!}<span>Restaurar</span></button>
                        @if ($can['delete'])
                            <button type="button" class="mx-icbtn mx-icbtn--danger" data-mx-one="destroy" data-mx-confirm="¿Eliminar definitivamente esta conversación? No se puede deshacer." title="Eliminar definitivamente">{!! $U::icon('trash') !!}<span>Eliminar definitivamente</span></button>
                        @endif
                    @else
                        <button type="button" class="mx-icbtn" data-mx-one="unread" title="Marcar como no leído">{!! $U::icon('unread') !!}<span>No leído</span></button>
                        <button type="button" class="mx-icbtn {{ $starred ? 'is-on' : '' }}" data-mx-one="{{ $starred ? 'unstar' : 'star' }}" title="{{ $starred ? 'Quitar destacado' : 'Destacar' }}">{!! $U::icon('star') !!}<span>{{ $starred ? 'Destacado' : 'Destacar' }}</span></button>
                        <details class="mx-dd">
                            <summary class="mx-icbtn" title="Mover a carpeta">{!! $U::icon('move') !!}<span>Mover</span></summary>
                            <div class="mx-dd-menu">
                                @foreach ($moveTargets as $r)
                                    @continue((int) $r['folder']->id === (int) $ctxFolderId)
                                    <button type="button" data-mx-one="move" data-folder="{{ $r['folder']->id }}" style="padding-left: {{ 9 + $r['depth'] * 12 }}px">{!! $U::icon($r['folder']->role) !!} {{ $r['label'] }}</button>
                                @endforeach
                            </div>
                        </details>
                        <button type="button" class="mx-icbtn mx-icbtn--danger" data-mx-one="trash" title="Enviar a la Papelera">{!! $U::icon('trash') !!}<span>Papelera</span></button>
                    @endif
                @endif
                <span class="mx-sp"></span>
                <a class="mx-icbtn" href="{{ route('admin.emails.threads.print', array_merge(['thread' => $selected->id], $ctxParams)) }}" target="_blank" rel="noopener" title="Imprimir">{!! $U::icon('print') !!}<span>Imprimir</span></a>
            </div>

            <div class="mx-rmeta">
                <label class="mx-field">Categoría
                    <select data-mx-post="{{ route('admin.emails.threads.category', $selected) }}" data-mx-name="category" @disabled(! $can['edit'])>
                        <option value="">Sin clasificar</option>
                        @foreach (\App\Models\Mail\EmailThread::CATEGORIES as $ck => $cl)
                            <option value="{{ $ck }}" @selected($selected->category === $ck)>{{ $cl }}</option>
                        @endforeach
                        @if ($selected->category && ! isset(\App\Models\Mail\EmailThread::CATEGORIES[$selected->category]))
                            <option value="{{ $selected->category }}" selected>{{ $selected->category }}</option>
                        @endif
                    </select>
                </label>
                <label class="mx-field">Asignado
                    <select data-mx-post="{{ route('admin.emails.threads.assign', $selected) }}" data-mx-name="assigned_to" @disabled(! $can['edit'])>
                        <option value="">Sin asignar</option>
                        @foreach ($users as $u)
                            <option value="{{ $u->id }}" @selected((int) $selected->assigned_to === (int) $u->id)>{{ $u->first_name }} {{ $u->last_name }}{{ (int) $u->id === (int) auth()->id() ? ' (yo)' : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <details class="mx-dd" data-mx-labels="{{ route('admin.emails.threads.labels', $selected) }}">
                    <summary class="mx-field" style="cursor: {{ $can['edit'] ? 'pointer' : 'default' }}">{!! $U::icon('tag') !!} Etiquetas
                        @foreach ($selected->labels as $lb)<span class="mx-tag mx-tag--label" style="--c: {{ $lb->color }}">{{ $lb->name }}</span>@endforeach
                    </summary>
                    @if ($can['edit'])
                        <div class="mx-dd-menu">
                            @forelse ($labels as $label)
                                <label><input type="checkbox" value="{{ $label->id }}" data-mx-label @checked(in_array($label->id, $selLabelIds))> <span class="mx-dot" style="--c: {{ $label->color }}"></span> {{ $label->name }}</label>
                            @empty
                                <span class="mx-dd-h">Sin etiquetas. Se crean en Integraciones.</span>
                            @endforelse
                        </div>
                    @endif
                </details>
            </div>
        </div>

        <div class="mx-reader-grid">
            <div class="mx-msgs">
                @foreach ($messages as $m)
                    @php
                        $open = $loop->last || $m->is_bounce || $m->send_status === 'failed';
                        $fromMe = strtolower((string) $m->from_email) === $own;
                        $who = $fromMe ? 'Yo' : $U::who($m->from_name, $m->from_email);
                        $files = $m->attachments->where('is_inline', false);
                        $remote = $R::hasRemoteImages($m->html_body);
                    @endphp
                    <article class="mx-msg {{ $open ? 'is-open' : '' }} {{ ! $m->is_read && $m->direction === 'in' ? 'is-unread' : '' }}" data-mx-msg="{{ $m->id }}">
                        <button type="button" class="mx-msg-h" data-mx-toggle aria-expanded="{{ $open ? 'true' : 'false' }}">
                            <span class="mx-av" style="--h: {{ $U::avatarHue($m->from_email) }}" aria-hidden="true">{{ $U::initials($fromMe ? ($account->from_name ?: $account->name) : $who) }}</span>
                            <span class="mx-msg-who">
                                <b>{{ $who }}</b>@if (! $fromMe && $m->from_email)<small style="white-space:nowrap">&lt;{{ $m->from_email }}&gt;</small>@endif
                                @if ($m->is_draft)<span class="mx-tag mx-tag--draft">Borrador</span>@endif
                                <span class="mx-msg-to">Para: {{ collect((array) $m->to)->map(fn ($r) => strtolower($r['email'] ?? '') === $own ? 'mí' : $U::who($r['name'] ?? null, $r['email'] ?? null))->implode(', ') ?: '—' }}@if ($m->cc) · CC: {{ collect((array) $m->cc)->map(fn ($r) => $U::who($r['name'] ?? null, $r['email'] ?? null))->implode(', ') }}@endif</span>
                                <span class="mx-msg-snip">{{ $m->snippet }}</span>
                            </span>
                            <span class="mx-msg-date">@if ($files->count()){!! $U::icon('clip') !!}@endif @if ($m->is_starred)<span style="color:#f59e0b">★</span>@endif {{ $U::shortDate($m->sent_at) }}</span>
                        </button>
                        <div class="mx-msg-b">
                            <dl class="mx-hdrs">
                                <dt>De</dt><dd>{{ $U::address(['email' => $m->from_email, 'name' => $m->from_name]) }}</dd>
                                <dt>Para</dt><dd>{{ $U::addressList($m->to) ?: '—' }}</dd>
                                @if ($m->cc)<dt>CC</dt><dd>{{ $U::addressList($m->cc) }}</dd>@endif
                                @if ($m->bcc)<dt>CCO</dt><dd>{{ $U::addressList($m->bcc) }}</dd>@endif
                                <dt>Fecha</dt><dd>{{ $U::longDate($m->sent_at) }}</dd>
                                @if ($m->folder)<dt>Carpeta</dt><dd>{{ $mq->folderLabel($m->folder) }}</dd>@endif
                            </dl>

                            @if ($m->is_bounce)
                                <div class="mx-bounce" role="alert">{!! $U::icon('alert') !!}<span><b>No entregado{{ $m->bounce_recipient ? ' a ' . $m->bounce_recipient : '' }}</b>{{ $m->bounce_status ? ': ' . $m->bounce_status : '' }}. Revisa que la dirección esté bien escrita o comunícate por otro medio.</span></div>
                            @endif
                            @if ($m->send_status === 'failed')
                                <div class="mx-bounce" role="alert">{!! $U::icon('alert') !!}<span><b>No se pudo enviar</b>{{ $m->send_error ? ': ' . \Illuminate\Support\Str::limit($m->send_error, 200) : '' }}</span></div>
                            @elseif ($m->send_status === 'queued')
                                <div class="mx-imgs" role="status">Enviando…</div>
                            @endif
                            @if ($remote)
                                <div class="mx-imgs" data-mx-imgs>Las imágenes remotas están ocultas para proteger tu privacidad. <button type="button" data-mx-show-images>Mostrar imágenes</button></div>
                            @endif

                            <iframe class="mx-body" title="Contenido del correo" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer"
                                    data-src="{{ route('admin.emails.messages.body', $m) }}" @if ($open) src="{{ route('admin.emails.messages.body', $m) }}" @endif></iframe>

                            @if ($files->count())
                                <div class="mx-atts">
                                    @foreach ($files as $a)
                                        @php $previewable = in_array(strtolower((string) $a->mime), \App\Http\Controllers\Backend\Mail\MailAttachmentController::PREVIEWABLE, true); @endphp
                                        <div class="mx-att">
                                            {!! $U::icon(str_starts_with((string) $a->mime, 'image/') ? 'image' : 'file') !!}
                                            <span class="mx-att-name" title="{{ $a->filename }}">{{ $a->filename }}</span>
                                            <small>{{ $U::size($a->size) }}</small>
                                            @if ($previewable)<a href="{{ route('admin.emails.attachments.show', $a) }}" target="_blank" rel="noopener" title="Ver" aria-label="Ver {{ $a->filename }}">{!! $U::icon('eye') !!}</a>@endif
                                            <a href="{{ route('admin.emails.attachments.show', ['attachment' => $a->id, 'download' => 1]) }}" title="Descargar" aria-label="Descargar {{ $a->filename }}">{!! $U::icon('download') !!}</a>
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                            <div class="mx-msg-foot">
                                @if ($m->is_draft && $can['create'])
                                    <a class="erp-btn erp-btn--primary erp-btn--sm" href="{{ route('admin.emails.compose', ['draft' => $m->id, 'back' => $here]) }}">{!! $U::icon('pen') !!} Continuar editando</a>
                                @elseif ($can['create'])
                                    <a class="mx-icbtn" href="{{ route('admin.emails.compose', ['mode' => 'reply', 'message' => $m->id, 'back' => $here]) }}">{!! $U::icon('reply') !!} Responder</a>
                                    <a class="mx-icbtn" href="{{ route('admin.emails.compose', ['mode' => 'reply_all', 'message' => $m->id, 'back' => $here]) }}">{!! $U::icon('replyall') !!} A todos</a>
                                    <a class="mx-icbtn" href="{{ route('admin.emails.compose', ['mode' => 'forward', 'message' => $m->id, 'back' => $here]) }}">{!! $U::icon('forward') !!} Reenviar</a>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>

            <aside class="mx-side" aria-label="Datos del contacto">
                @if ($party)
                    <div class="mx-card">
                        <h3>{{ $party['type_label'] }}
                            @if ($can['edit'])<button type="button" data-mx-unlink="{{ $party['type'] }}" title="Quitar la liga con este {{ strtolower($party['type_label']) }}">Desligar</button>@endif
                        </h3>
                        <p class="mx-card-name">@if ($party['url'])<a href="{{ $party['url'] }}">{{ $party['name'] }}</a>@else{{ $party['name'] }}@endif</p>
                        <dl class="mx-kv">
                            @if ($party['company'])<dt>Empresa</dt><dd>{{ $party['company'] }}</dd>@endif
                            @if ($party['email'])<dt>Correo</dt><dd>{{ $party['email'] }}</dd>@endif
                            @if ($party['phone'])<dt>Teléfono</dt><dd><a href="tel:{{ preg_replace('/[^\d+]/', '', $party['phone']) }}">{{ $party['phone'] }}</a></dd>@endif
                            @if ($party['rfc'])<dt>RFC</dt><dd>{{ $party['rfc'] }}</dd>@endif
                        </dl>
                        @if (! empty($party['quotes']))
                            <div class="mx-sec" style="padding-left:0">Cotizaciones recientes</div>
                            <ul class="mx-links">
                                @foreach ($party['quotes'] as $q)
                                    <li>@if ($q['url'])<a href="{{ $q['url'] }}">{{ $q['label'] }}</a>@else{{ $q['label'] }}@endif <span>· {{ $q['sub'] }}</span></li>
                                @endforeach
                            </ul>
                        @endif
                        @if (! empty($party['orders']))
                            <div class="mx-sec" style="padding-left:0">Pedidos recientes</div>
                            <ul class="mx-links">
                                @foreach ($party['orders'] as $o)
                                    <li>@if ($o['url'])<a href="{{ $o['url'] }}">{{ $o['label'] }}</a>@else{{ $o['label'] }}@endif <span>· {{ $o['sub'] }}</span></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif

                @if ($can['edit'])
                    <div class="mx-card">
                        <h3>{{ $party ? 'Ligar a otro registro' : 'Ligar a cliente, proveedor o lead' }}</h3>
                        <div class="mx-link-search" data-mx-linker data-url="{{ route('admin.emails.threads.link', $selected) }}">
                            <input type="search" placeholder="Buscar nombre, empresa o correo…" autocomplete="off" aria-label="Buscar cliente, proveedor o lead" value="">
                        </div>
                        @if (! $party && $extEmail)
                            <p class="mx-note">{{ $extEmail }} no está registrado.</p>
                            <div class="mx-quick">
                                @if ($can['create_customer'])
                                    <details class="mx-dd">
                                        <summary class="erp-btn erp-btn--sm">+ Crear cliente</summary>
                                        <form class="mx-qform" data-mx-quickform="{{ route('admin.emails.threads.create-customer', $selected) }}">
                                            <input name="name" value="{{ str_contains($extName, '@') ? '' : $extName }}" placeholder="Nombre" required maxlength="200" aria-label="Nombre">
                                            <input name="company" placeholder="Empresa" maxlength="150" aria-label="Empresa">
                                            <input name="phone" placeholder="Teléfono" maxlength="30" aria-label="Teléfono">
                                            <input name="email" type="email" value="{{ $extEmail }}" required maxlength="150" aria-label="Correo">
                                            <button class="erp-btn erp-btn--primary erp-btn--sm" type="submit">Crear y ligar</button>
                                        </form>
                                    </details>
                                @endif
                            </div>
                        @endif
                        {{-- Crear lead (con el historial del hilo) aunque el contacto ya sea cliente; o ir a su lead. --}}
                        @if ($selected->lead_id)
                            <a class="erp-btn erp-btn--sm" style="margin-top:8px" href="{{ route('admin.leads-inbox.index', ['lead' => $selected->lead_id, 'inbox' => \App\Models\Lead::inboxOf(\App\Models\Lead::whereKey($selected->lead_id)->value('source'))]) }}">Ver en Bandeja de leads</a>
                        @elseif ($can['create_lead'] && $extEmail)
                            <button type="button" class="erp-btn erp-btn--sm" style="margin-top:8px" data-mx-quick="{{ route('admin.emails.threads.create-lead', $selected) }}" data-email="{{ $extEmail }}" data-name="{{ str_contains($extName, '@') ? '' : $extName }}" title="Crea el lead con los correos de esta conversación y lo pasa a Inbox de correo">+ Crear lead (Inbox de correo)</button>
                        @endif
                    </div>
                @endif
            </aside>
        </div>
    </div>
@endif
