<div class="pvf-panel" data-sap-tab-panel="config" @if ($activeTab !== 'config') hidden @endif>
    <div class="pvf-secs">
        <section class="pvf-sec is-main">
            <div class="pvf-sec__head"><span class="pvf-sec__t">Servidor de salida</span>
                @if ($canEdit)<button type="button" class="sbtn iv2-btn" data-iv2-test="smtp">Probar conexión</button>@endif
            </div>
            <div class="pvf-form">
                @include('admin.integrations-v2.ficha._field', ['k' => 'mail_host', 'l' => 'Servidor SMTP', 'req' => true, 'mono' => true, 'value' => $smtp['mail_host']])
                @include('admin.integrations-v2.ficha._field', ['k' => 'mail_port', 'l' => 'Puerto', 'req' => true, 'value' => $smtp['mail_port']])
                @include('admin.integrations-v2.ficha._field', ['k' => 'mail_encryption', 'l' => 'Cifrado', 'type' => 'select', 'req' => true, 'value' => $smtp['mail_encryption'] ?: 'ssl', 'options' => ['ssl' => 'SSL', 'tls' => 'TLS', 'none' => 'Sin cifrado']])
                @include('admin.integrations-v2.ficha._field', ['k' => 'mail_username', 'l' => 'Usuario', 'hint' => 'Correo completo', 'value' => $smtp['mail_username']])
                @include('admin.integrations-v2.ficha._field', ['k' => 'mail_password', 'l' => 'Contraseña', 'type' => 'secret', 'full' => true, 'saved' => $smtpHints['mail_password'] ? 'Guardada' : null, 'hint' => 'Se guarda cifrada'])
            </div>
            <div class="pvf-sec__note">«Probar conexión» usa los datos ya guardados y no envía ningún correo.</div>
        </section>
        <section class="pvf-sec is-side">
            <div class="pvf-sec__head"><span class="pvf-sec__t">Remitente</span></div>
            <div class="pvf-form">
                @include('admin.integrations-v2.ficha._field', ['k' => 'mail_from_address', 'l' => 'Correo remitente', 'req' => true, 'full' => true, 'value' => $smtp['mail_from_address']])
                @include('admin.integrations-v2.ficha._field', ['k' => 'mail_from_name', 'l' => 'Nombre del remitente', 'full' => true, 'value' => $smtp['mail_from_name']])
                @include('admin.integrations-v2.ficha._field', ['k' => 'mail_signature', 'l' => 'Firma', 'type' => 'area', 'full' => true, 'value' => $smtp['mail_signature']])
            </div>
        </section>
        <section class="pvf-sec is-main">
            <div class="pvf-sec__head"><span class="pvf-sec__t">Respuestas a clientes (bandeja de leads)</span></div>
            <div class="pvf-form">
                @include('admin.integrations-v2.ficha._field', ['k' => 'mail_inbox_from_address', 'l' => 'Correo remitente', 'value' => $smtp['mail_inbox_from_address']])
                @include('admin.integrations-v2.ficha._field', ['k' => 'mail_inbox_from_name', 'l' => 'Nombre del remitente', 'value' => $smtp['mail_inbox_from_name']])
                @include('admin.integrations-v2.ficha._field', ['k' => 'mail_inbox_username', 'l' => 'Usuario', 'value' => $smtp['mail_inbox_username']])
                @include('admin.integrations-v2.ficha._field', ['k' => 'mail_inbox_password', 'l' => 'Contraseña', 'type' => 'secret', 'saved' => $smtpHints['mail_inbox_password'] ? 'Guardada' : null])
            </div>
            <div class="pvf-sec__note">Usa el mismo servidor, puerto y cifrado de arriba.</div>
        </section>
        @if ($canEdit && ! $editing)
            <section class="pvf-sec is-side">
                <div class="pvf-sec__head"><span class="pvf-sec__t">Enviar una prueba</span></div>
                <div class="iv2-send"><input type="email" class="fld pvf-in" id="iv2TestTo" placeholder="nombre@empresa.com" aria-label="Correo de destino" autocomplete="off"><button type="button" class="sbtn iv2-btn" data-iv2-send>Enviar prueba</button></div>
                <div class="pvf-sec__note">La prueba de cotización con PDF y el webhook de rebotes siguen en la <a href="{{ $classicUrl }}">pantalla clásica</a>.</div>
            </section>
        @endif
    </div>
</div>
