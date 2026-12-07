{{--
    Panel «Correo (buzón IMAP)» de Integraciones (Gestión de correos).
    Pestañas: Buzón (alta/edición, probar conexión, sincronizar, estado),
    Etiquetas y Reglas (parcial _mail_labels_rules_panel).
    Datos: MailAccountController::panelData(). Rutas: admin.integrations.mail-account.*,
    admin.integrations.mail-labels.*, admin.integrations.mail-rules.*.
    Todo el CSS/JS va aquí, inline (sin build de Vite).
--}}
@php
    $mail = \App\Http\Controllers\Backend\Integrations\MailAccountController::panelData();
    $mailAccount = $mail['account'] ?? null;
    $mailCanEdit = (bool) auth()->user()?->hasPermission('settings', 'edit');
    $mailForm = $mailAccount ? $mailAccount->only([
        'name', 'email', 'from_name', 'username', 'imap_host', 'imap_port', 'imap_encryption',
        'smtp_host', 'smtp_port', 'smtp_encryption', 'signature_html', 'default_assignee_id',
        'intake_mode', 'import_days', 'sync_enabled',
    ]) : array_merge($mail['defaults'] ?? [], [
        'signature_html' => null, 'default_assignee_id' => null, 'intake_mode' => 'n8n',
        'import_days' => null, 'sync_enabled' => true,
    ]);
    $mf = fn (string $k, $default = null) => old($k, $mailForm[$k] ?? $default);
    $mailImportDays = old('import_days', ($mailForm['import_days'] ?? null) === null ? 'all' : (string) $mailForm['import_days']);
    $mailIntake = $mf('intake_mode', 'n8n');
    $mailSyncOn = old('_mail_account_form') ? (bool) old('sync_enabled') : (bool) ($mailForm['sync_enabled'] ?? true);
    $mailConfigured = (bool) $mailAccount;
    $mailBadge = ! $mailAccount ? 'Sin configurar'
        : ($mailAccount->last_error ? 'Con errores' : ($mailAccount->last_synced_at ? 'Sincronizando' : 'Configurado'));
@endphp

<style>
    .mailcfg-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0 16px; }
    .mailcfg-card { border: 1px solid #e5e7eb; border-radius: 10px; padding: 16px 18px; margin-bottom: 16px; background: #fff; }
    .mailcfg-card h3 { margin: 0 0 10px; font-size: 15px; font-weight: 700; color: #141516; }
    .mailcfg-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 12px; }
    .mailcfg-stat { background: #f9fafb; border-radius: 8px; padding: 10px 12px; }
    .mailcfg-stat b { display: block; font-size: 18px; color: #141516; }
    .mailcfg-stat span { font-size: 12px; color: #6b7280; }
    .mailcfg-bar { height: 8px; background: #f3f4f6; border-radius: 99px; overflow: hidden; margin: 6px 0 4px; }
    .mailcfg-bar i { display: block; height: 100%; background: #ff6213; border-radius: 99px; transition: width .3s; }
    .mailcfg-err { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; border-radius: 8px; padding: 10px 12px; font-size: 13px; margin-bottom: 12px; word-break: break-word; }
    .mailcfg-ok { background: #ecfdf5; color: #166534; border: 1px solid #bbf7d0; border-radius: 8px; padding: 10px 12px; font-size: 13px; margin-bottom: 12px; }
    .mailcfg-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .mailcfg-table th { text-align: left; font-size: 11px; text-transform: uppercase; color: #6b7280; font-weight: 700; padding: 6px 8px; border-bottom: 1px solid #e5e7eb; }
    .mailcfg-table td { padding: 7px 8px; border-bottom: 1px solid #f3f4f6; vertical-align: middle; }
    .mailcfg-role { display: inline-block; padding: 2px 8px; border-radius: 99px; background: #eef2ff; color: #3730a3; font-size: 11px; font-weight: 600; }
    .mailcfg-role.custom { background: #f3f4f6; color: #4b5563; }
    .mailcfg-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 8px; }
    .mailcfg-btn-ghost { background: #fff; border: 1px solid #d1d5db; color: #141516; border-radius: 8px; padding: 9px 14px; font-weight: 600; font-size: 13px; cursor: pointer; }
    .mailcfg-btn-ghost:hover { background: #f9fafb; }
    .mailcfg-btn-ghost[disabled], .mailcfg-actions button[disabled] { opacity: .55; cursor: not-allowed; }
    .mailcfg-btn-danger { background: #fff; border: 1px solid #fecaca; color: #b91c1c; border-radius: 8px; padding: 6px 10px; font-weight: 600; font-size: 12px; cursor: pointer; }
    .mailcfg-radio-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 10px; }
    .mailcfg-radio-card { display: flex; gap: 10px; border: 1px solid #e5e7eb; border-radius: 10px; padding: 12px 14px; cursor: pointer; background: #fff; }
    .mailcfg-radio-card:has(input:checked) { border-color: #ff6213; background: #fff7f2; }
    .mailcfg-radio-card strong { display: block; font-size: 14px; color: #141516; }
    .mailcfg-radio-card span { font-size: 12.5px; color: #6b7280; line-height: 1.45; }
    .mailcfg-switch { display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 14px; font-weight: 600; color: #141516; }
    .mailcfg-switch input { width: 18px; height: 18px; accent-color: #ff6213; }
    .mailcfg-details { border: 1px solid #e5e7eb; border-radius: 10px; padding: 0 14px; margin: 6px 0 16px; }
    .mailcfg-details summary { cursor: pointer; padding: 12px 0; font-weight: 700; font-size: 14px; color: #141516; }
    .mailcfg-preview { width: 100%; min-height: 110px; border: 1px dashed #d1d5db; border-radius: 8px; background: #fff; }
    .mailcfg-result { margin-top: 14px; display: none; }
    .mailcfg-result.show { display: block; }
    .mailcfg-muted { color: #6b7280; font-size: 12.5px; }
    .mailcfg-legacy { border: 1px dashed #ff6213; background: #fff7f2; border-radius: 10px; padding: 14px 16px; margin-bottom: 16px; }
    .mailcfg-spin { display: inline-block; width: 12px; height: 12px; border: 2px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: mailcfgSpin .7s linear infinite; vertical-align: -2px; margin-right: 6px; }
    @keyframes mailcfgSpin { to { transform: rotate(360deg); } }
</style>

<div class="integr-panel" id="integrPanel-mail-imap">
    <div class="integr-panel-card">
        <div class="integr-panel-header">
            <div class="integr-panel-avatar">IM</div>
            <div class="integr-panel-header-text">
                <div class="integr-panel-title-row">
                    <h2>Correo · Buzón (IMAP)</h2>
                    <span class="integr-badge {{ $mailConfigured && ! $mailAccount->last_error ? 'is-on' : '' }}">{{ $mailBadge }}</span>
                </div>
                <p class="integr-panel-desc">
                    Conecta el buzón de Hostinger para la <strong>Gestión de correos</strong>: el sistema descarga
                    todas las carpetas (entrada, enviados, borradores, spam, papelera…) por IMAP y envía por SMTP.
                    Aquí también se administran las etiquetas y las reglas de clasificación.
                </p>
            </div>
        </div>

        <div class="integr-tabs">
            <button type="button" class="integr-tab active" data-tab="buzon">Buzón</button>
            <button type="button" class="integr-tab" data-tab="etiquetas">Etiquetas</button>
            <button type="button" class="integr-tab" data-tab="reglas">Reglas</button>
        </div>

        {{-- ================= Buzón ================= --}}
        <div class="integr-tab-content active" data-tab-content="buzon">
            @if (! ($mail['ready'] ?? false))
                <div class="mailcfg-err">Faltan las tablas de correo. Corre <code>php artisan migrate</code>.</div>
            @else
                @if (session('error') && in_array(request('panel'), ['mail-imap'], true))
                    <div class="mailcfg-err">{{ session('error') }}</div>
                @endif

                @if ($mailAccount)
                    <div class="mailcfg-card" id="mailStatusCard">
                        <h3>Estado de la sincronización</h3>
                        <div id="mailStatusBody"></div>
                        @if ($mailCanEdit)
                            <div class="mailcfg-actions">
                                <button type="button" class="pform-btn primary" id="mailSyncBtn"
                                    data-url="{{ route('admin.integrations.mail-account.sync', $mailAccount) }}"
                                    {{ ($mail['syncAvailable'] ?? false) ? '' : 'disabled' }}>Sincronizar ahora</button>
                                <span class="mailcfg-muted">Descarga hasta 100 correos nuevos por carpeta. La sincronización automática corre cada minuto.</span>
                            </div>
                            <div class="mailcfg-result" id="mailSyncResult"></div>
                        @endif
                    </div>
                @elseif ($mail['legacyReady'] ?? false)
                    <div class="mailcfg-legacy">
                        <strong>Ya tienes guardado el buzón de la bandeja de leads.</strong>
                        <p class="mailcfg-muted" style="margin:4px 0 10px;">
                            Puedes crear el buzón con esos mismos datos ({{ $mail['defaults']['email'] ?? '' }}) y los servidores de Hostinger,
                            o revisar y completar el formulario de abajo (ya viene pre-llenado).
                        </p>
                        @if ($mailCanEdit)
                            <form method="POST" action="{{ route('admin.integrations.mail-account.import-legacy') }}" style="margin:0;">
                                @csrf
                                <button type="submit" class="pform-btn primary">Usar los datos del buzón de leads</button>
                            </form>
                        @endif
                    </div>
                @endif

                <form method="POST" id="mailAccountForm"
                    action="{{ $mailAccount ? route('admin.integrations.mail-account.update', $mailAccount) : route('admin.integrations.mail-account.store') }}"
                    data-test-url="{{ route('admin.integrations.mail-account.test') }}"
                    data-account-id="{{ $mailAccount?->id }}">
                    @csrf
                    @if ($mailAccount) @method('PUT') @endif
                    <input type="hidden" name="_mail_account_form" value="1">

                    <div class="pform-panel-wrap">
                        <div class="pform-panel">
                            <h2 class="pform-panel-title">{{ $mailAccount ? 'Datos del buzón' : 'Conectar buzón' }}</h2>
                            <p class="pform-hint" style="margin-bottom:16px;">
                                Para Hostinger: IMAP <code>imap.hostinger.com</code> puerto <code>993</code> SSL y
                                SMTP <code>smtp.hostinger.com</code> puerto <code>465</code> SSL (ya vienen puestos en «Avanzado»).
                            </p>

                            <div class="mailcfg-grid">
                                <div class="pform-field">
                                    <label class="pform-label" for="mail_acc_name">Nombre del buzón</label>
                                    <input type="text" id="mail_acc_name" name="name" class="pform-input" maxlength="120"
                                        value="{{ $mf('name') }}" placeholder="Administración">
                                </div>
                                <div class="pform-field">
                                    <label class="pform-label" for="mail_acc_email">Correo</label>
                                    <input type="email" id="mail_acc_email" name="email" class="pform-input" maxlength="190"
                                        value="{{ $mf('email') }}" placeholder="administracion@equitermindustries.com.mx">
                                </div>
                                <div class="pform-field">
                                    <label class="pform-label" for="mail_acc_from_name">Nombre del remitente</label>
                                    <input type="text" id="mail_acc_from_name" name="from_name" class="pform-input" maxlength="120"
                                        value="{{ $mf('from_name') }}" placeholder="Equiterm Industries">
                                </div>
                                <div class="pform-field">
                                    <label class="pform-label" for="mail_acc_username">Usuario (correo completo)</label>
                                    <input type="text" id="mail_acc_username" name="username" class="pform-input" maxlength="190"
                                        value="{{ $mf('username') }}" autocomplete="off" placeholder="administracion@equitermindustries.com.mx">
                                </div>
                                <div class="pform-field">
                                    <label class="pform-label" for="mail_acc_password">Contraseña</label>
                                    <input type="password" id="mail_acc_password" name="password" class="pform-input" maxlength="255"
                                        autocomplete="new-password"
                                        placeholder="{{ $mailAccount ? '••••••••  (guardada — deja vacío para no cambiar)' : (($mail['legacyReady'] ?? false) ? 'Vacío = usar la contraseña guardada del buzón de leads' : 'Contraseña del buzón') }}">
                                    <p class="pform-hint">Se guarda cifrada y nunca se vuelve a mostrar.@if ($mailAccount) Déjala vacía para no cambiarla.@endif</p>
                                </div>
                            </div>

                            <details class="mailcfg-details" {{ $errors->hasAny(['imap_host', 'imap_port', 'imap_encryption', 'smtp_host', 'smtp_port', 'smtp_encryption']) ? 'open' : '' }}>
                                <summary>Avanzado: servidores IMAP y SMTP</summary>
                                <div class="mailcfg-grid">
                                    <div class="pform-field">
                                        <label class="pform-label" for="mail_acc_imap_host">Servidor IMAP</label>
                                        <input type="text" id="mail_acc_imap_host" name="imap_host" class="pform-input" maxlength="190"
                                            value="{{ $mf('imap_host', 'imap.hostinger.com') }}">
                                    </div>
                                    <div class="pform-field">
                                        <label class="pform-label" for="mail_acc_imap_port">Puerto IMAP</label>
                                        <input type="number" id="mail_acc_imap_port" name="imap_port" class="pform-input" min="1" max="65535"
                                            value="{{ $mf('imap_port', 993) }}">
                                    </div>
                                    <div class="pform-field">
                                        <label class="pform-label" for="mail_acc_imap_encryption">Cifrado IMAP</label>
                                        <select id="mail_acc_imap_encryption" name="imap_encryption" class="pform-input">
                                            @foreach (\App\Http\Controllers\Backend\Integrations\MailAccountController::ENCRYPTIONS as $k => $label)
                                                <option value="{{ $k }}" @selected($mf('imap_encryption', 'ssl') === $k)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="pform-field">
                                        <label class="pform-label" for="mail_acc_smtp_host">Servidor SMTP</label>
                                        <input type="text" id="mail_acc_smtp_host" name="smtp_host" class="pform-input" maxlength="190"
                                            value="{{ $mf('smtp_host', 'smtp.hostinger.com') }}">
                                    </div>
                                    <div class="pform-field">
                                        <label class="pform-label" for="mail_acc_smtp_port">Puerto SMTP</label>
                                        <input type="number" id="mail_acc_smtp_port" name="smtp_port" class="pform-input" min="1" max="65535"
                                            value="{{ $mf('smtp_port', 465) }}">
                                    </div>
                                    <div class="pform-field">
                                        <label class="pform-label" for="mail_acc_smtp_encryption">Cifrado SMTP</label>
                                        <select id="mail_acc_smtp_encryption" name="smtp_encryption" class="pform-input">
                                            @foreach (\App\Http\Controllers\Backend\Integrations\MailAccountController::ENCRYPTIONS as $k => $label)
                                                <option value="{{ $k }}" @selected($mf('smtp_encryption', 'ssl') === $k)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </details>

                            <div class="pform-field">
                                <label class="pform-label">Modo de recepción (leads y tareas)</label>
                                <div class="mailcfg-radio-cards">
                                    <label class="mailcfg-radio-card">
                                        <input type="radio" name="intake_mode" value="n8n" @checked($mailIntake === 'n8n')>
                                        <div>
                                            <strong>N8N (actual)</strong>
                                            <span>N8N sigue creando los leads y tareas de los correos que llegan, como hoy.
                                                El sistema solo sincroniza y muestra los correos (no crea leads, para no duplicar).</span>
                                        </div>
                                    </label>
                                    <label class="mailcfg-radio-card">
                                        <input type="radio" name="intake_mode" value="system" @checked($mailIntake === 'system')>
                                        <div>
                                            <strong>Sistema</strong>
                                            <span>El sistema crea los leads y tareas al recibir cada correo nuevo.
                                                <b style="color:#b45309;">Apaga los flujos de recepción de correo en N8N</b> para no duplicar leads.</span>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <div class="mailcfg-grid">
                                <div class="pform-field">
                                    <label class="pform-label" for="mail_acc_assignee">Responsable por defecto</label>
                                    <select id="mail_acc_assignee" name="default_assignee_id" class="pform-input">
                                        <option value="">— Sin asignar —</option>
                                        @foreach ($mail['users'] ?? [] as $u)
                                            <option value="{{ $u->id }}" @selected((string) $mf('default_assignee_id') === (string) $u->id)>{{ trim($u->first_name . ' ' . $u->last_name) }}</option>
                                        @endforeach
                                    </select>
                                    <p class="pform-hint">A quién se asignan las conversaciones (y leads, en modo Sistema) si ninguna regla dice otra cosa.</p>
                                </div>
                                <div class="pform-field">
                                    <label class="pform-label" for="mail_acc_import_days">Importar historial</label>
                                    <select id="mail_acc_import_days" name="import_days" class="pform-input">
                                        @foreach (\App\Http\Controllers\Backend\Integrations\MailAccountController::IMPORT_DAYS as $k => $label)
                                            <option value="{{ $k }}" @selected((string) $mailImportDays === (string) $k)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <p class="pform-hint">Solo para la primera descarga; después se sincroniza todo lo nuevo.</p>
                                </div>
                            </div>

                            <div class="pform-field">
                                <label class="pform-label" for="mail_acc_signature">Firma (HTML)</label>
                                <textarea id="mail_acc_signature" name="signature_html" class="pform-input" rows="5" maxlength="20000"
                                    placeholder="<p>Saludos,<br><strong>Equipo Equiterm</strong></p>">{{ $mf('signature_html') }}</textarea>
                                <p class="pform-hint" style="margin-bottom:6px;">Se agrega al final de los correos enviados desde la Gestión de correos. Vista previa:</p>
                                <iframe id="mailSignaturePreview" class="mailcfg-preview" sandbox="" title="Vista previa de la firma"></iframe>
                            </div>

                            <div class="pform-field">
                                <input type="hidden" name="sync_enabled" value="0">
                                <label class="mailcfg-switch">
                                    <input type="checkbox" name="sync_enabled" value="1" @checked($mailSyncOn)>
                                    Sincronización activa
                                </label>
                                <p class="pform-hint">Si la apagas, el buzón deja de descargarse automáticamente (los correos ya importados se conservan).</p>
                            </div>

                            <div class="mailcfg-actions">
                                @if ($mailCanEdit)
                                    <button type="button" class="mailcfg-btn-ghost" id="mailTestBtn">Probar conexión</button>
                                    <button type="submit" class="pform-btn primary">Guardar</button>
                                @else
                                    <span class="mailcfg-muted">Solo lectura: necesitas permiso de edición en Configuración.</span>
                                @endif
                            </div>
                            <div class="mailcfg-result" id="mailTestResult"></div>
                        </div>
                    </div>
                </form>
            @endif
        </div>

        @if ($mail['ready'] ?? false)
            @include('admin.integrations.partials._mail_labels_rules_panel', ['mail' => $mail, 'mailCanEdit' => $mailCanEdit])
        @endif
    </div>
</div>

@if ($mail['ready'] ?? false)
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('#mailAccountForm input[name="_token"]')?.value || '';
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const num = n => Number(n || 0).toLocaleString('es-MX');

    // ---- Estado de la sincronización ----
    const statusBody = document.getElementById('mailStatusBody');
    const renderStatus = st => {
        if (!statusBody || !st) return;
        const folders = st.folders || [];
        let html = '';
        if (st.last_error) html += '<div class="mailcfg-err"><strong>Último error:</strong> ' + esc(st.last_error) + '</div>';
        html += '<div class="mailcfg-stats">'
            + '<div class="mailcfg-stat"><b>' + esc(st.last_synced_human || 'Nunca') + '</b><span>Última sincronización</span></div>'
            + '<div class="mailcfg-stat"><b>' + num(st.imported) + '</b><span>Correos importados</span></div>'
            + '<div class="mailcfg-stat"><b>' + num(st.threads) + '</b><span>Conversaciones</span></div>'
            + '<div class="mailcfg-stat"><b>' + num(folders.length) + '</b><span>Carpetas detectadas</span></div>'
            + '</div>';
        html += '<div class="mailcfg-muted">Importación inicial: ' + num(st.imported) + ' de ' + num(st.server_total)
            + ' correos en el servidor (' + (st.progress || 0) + '%)</div>'
            + '<div class="mailcfg-bar"><i style="width:' + (st.progress || 0) + '%"></i></div>'
            + '<p class="mailcfg-muted" style="margin:0 0 12px;">Aproximado: si elegiste importar solo los últimos días, nunca llegará al 100%.</p>';
        if (folders.length) {
            html += '<div style="overflow-x:auto;"><table class="mailcfg-table"><thead><tr><th>Carpeta</th><th>Tipo</th><th>Total</th><th>No leídos</th><th>Importados</th><th>Sincronizada</th></tr></thead><tbody>';
            folders.forEach(f => {
                html += '<tr><td><strong>' + esc(f.name) + '</strong><div class="mailcfg-muted">' + esc(f.path) + '</div></td>'
                    + '<td><span class="mailcfg-role ' + (f.role === 'custom' ? 'custom' : '') + '">' + esc(f.role_label) + '</span></td>'
                    + '<td>' + num(f.total) + '</td><td>' + num(f.unread) + '</td><td>' + num(f.imported) + '</td>'
                    + '<td class="mailcfg-muted">' + esc(f.synced_at || '—') + '</td></tr>';
            });
            html += '</tbody></table></div>';
        } else {
            html += '<p class="mailcfg-muted" style="margin:0;">Aún no se detectan carpetas: pulsa «Sincronizar ahora» o espera a la sincronización automática.</p>';
        }
        statusBody.innerHTML = html;
    };
    renderStatus(@json($mail['status'] ?? null));

    const busy = (btn, on, label) => {
        if (!btn) return;
        if (on) { btn.dataset.label = btn.textContent; btn.disabled = true; btn.innerHTML = '<span class="mailcfg-spin"></span>' + esc(label); }
        else { btn.disabled = false; btn.textContent = btn.dataset.label || btn.textContent; }
    };
    const postJson = async (url, body) => {
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body,
        });
        let data = {};
        try { data = await res.json(); } catch (e) {}
        return { res, data };
    };
    const validationText = data => data && data.errors
        ? Object.values(data.errors).flat().map(esc).join('<br>')
        : esc((data && data.message) || 'Error inesperado.');

    // ---- Sincronizar ahora ----
    const syncBtn = document.getElementById('mailSyncBtn');
    const syncResult = document.getElementById('mailSyncResult');
    syncBtn?.addEventListener('click', async () => {
        busy(syncBtn, true, 'Sincronizando…');
        syncResult.className = 'mailcfg-result';
        try {
            const { res, data } = await postJson(syncBtn.dataset.url, new FormData());
            if (data.status) renderStatus(data.status);
            let html = esc(data.message || (res.ok ? 'Listo.' : 'Falló la sincronización.'));
            const errs = data.summary?.errors || [];
            if (errs.length) html += '<ul style="margin:6px 0 0 18px;">' + errs.slice(0, 10).map(e => '<li>' + esc(e) + '</li>').join('') + '</ul>';
            syncResult.innerHTML = '<div class="' + (res.ok && data.ok ? 'mailcfg-ok' : 'mailcfg-err') + '">' + html + '</div>';
        } catch (e) {
            syncResult.innerHTML = '<div class="mailcfg-err">No se pudo contactar al servidor.</div>';
        }
        syncResult.classList.add('show');
        busy(syncBtn, false);
    });

    // ---- Probar conexión (con los datos del formulario, sin guardar) ----
    const form = document.getElementById('mailAccountForm');
    const testBtn = document.getElementById('mailTestBtn');
    const testResult = document.getElementById('mailTestResult');
    testBtn?.addEventListener('click', async () => {
        const fd = new FormData(form);
        fd.delete('_method');
        if (form.dataset.accountId) fd.append('account_id', form.dataset.accountId);
        busy(testBtn, true, 'Probando…');
        testResult.className = 'mailcfg-result';
        try {
            const { res, data } = await postJson(form.dataset.testUrl, fd);
            if (res.status === 422 && data.errors) {
                testResult.innerHTML = '<div class="mailcfg-err">' + validationText(data) + '</div>';
            } else {
                let html = '<div class="' + (data.ok ? 'mailcfg-ok' : 'mailcfg-err') + '"><strong>IMAP:</strong> '
                    + (data.ok ? 'conexión correcta. ' : 'falló. ') + esc(data.message || '') + '</div>';
                html += '<div class="' + (data.smtp_ok ? 'mailcfg-ok' : 'mailcfg-err') + '"><strong>SMTP:</strong> '
                    + (data.smtp_ok ? 'conexión correcta. ' : 'falló. ') + esc(data.smtp_message || '') + '</div>';
                const folders = data.folders || [];
                if (folders.length) {
                    html += '<div class="mailcfg-card"><h3>Carpetas detectadas (' + folders.length + ')</h3><table class="mailcfg-table"><thead><tr><th>Carpeta</th><th>Tipo</th></tr></thead><tbody>'
                        + folders.map(f => '<tr><td>' + esc(f.name) + (f.path !== f.name ? ' <span class="mailcfg-muted">' + esc(f.path) + '</span>' : '') + '</td><td><span class="mailcfg-role ' + (f.role === 'custom' ? 'custom' : '') + '">' + esc(f.role_label) + '</span></td></tr>').join('')
                        + '</tbody></table></div>';
                }
                testResult.innerHTML = html;
            }
        } catch (e) {
            testResult.innerHTML = '<div class="mailcfg-err">No se pudo contactar al servidor.</div>';
        }
        testResult.classList.add('show');
        busy(testBtn, false);
    });

    // ---- Vista previa de la firma ----
    const sig = document.getElementById('mail_acc_signature');
    const preview = document.getElementById('mailSignaturePreview');
    const renderSig = () => {
        if (!preview) return;
        preview.srcdoc = '<!doctype html><meta charset="utf-8"><body style="font-family:Arial,sans-serif;font-size:14px;color:#222;margin:10px;">'
            + (sig.value.trim() ? sig.value : '<span style="color:#9ca3af">Sin firma</span>') + '</body>';
    };
    sig?.addEventListener('input', renderSig);
    renderSig();
})();
</script>
@endif
