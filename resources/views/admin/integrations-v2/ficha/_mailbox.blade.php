<div class="pvf-panel" data-sap-tab-panel="config" @if ($activeTab !== 'config') hidden @endif>
    <div class="pvf-secs">
        <section class="pvf-sec is-main">
            <div class="pvf-sec__head"><span class="pvf-sec__t">Buzón conectado</span><a class="sbtn iv2-btn" href="{{ $classicUrl }}">Administrar</a></div>
            @if ($mailbox)
                <div class="lg-kv iv2-kv">
                    @foreach ([
                        ['Buzón', $mailbox->name], ['Correo', $mailbox->email],
                        ['Servidor IMAP', $mailbox->imap_host . ':' . $mailbox->imap_port],
                        ['Sincronización', $mailbox->sync_enabled ? 'Encendida' : 'Apagada'],
                        ['Última sincronización', $mailboxStatus['last_synced_human'] ?? 'Nunca'],
                        ['Correos importados', number_format($mailboxStatus['imported'] ?? 0)],
                    ] as [$kk, $kv])
                        <div class="lg-kv__row"><span class="lg-kv__k">{{ $kk }}</span><span class="lg-kv__v">{{ $kv ?: '—' }}</span></div>
                    @endforeach
                    @if ($mailbox->last_error)
                        <div class="lg-kv__row"><span class="lg-kv__k">Último error</span><span class="lg-kv__v" style="color:#b91c1c">{{ $mailbox->last_error }}</span></div>
                    @endif
                </div>
            @else
                <div class="pvf-sec__empty">Todavía no hay un buzón conectado.</div>
            @endif
            <div class="pvf-sec__note">La contraseña, las etiquetas y las reglas del buzón se cambian en «Administrar».</div>
        </section>
    </div>
</div>
