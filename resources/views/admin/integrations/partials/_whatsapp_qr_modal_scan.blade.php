{{-- Escanear el QR. Se abre justo después de crear una cuenta "WhatsApp QR", o desde
     "Reconectar" en una fila que no está conectada. El JS (partials/_whatsapp_scripts) sondea
     admin.whatsapp-accounts.qr-status cada ~2.5 s: el primer sondeo inicia la sesión
     (startSession), los siguientes solo consultan el estado. Todos devuelven
     {status, qr, reachable, message}; qr ya viene como data:image/png;base64,... y puede
     rotar mientras siga 'qr_pending' (los códigos de Baileys expiran). Al conectar se cierra solo. --}}
<div id="whatsappQrScanModal" class="del-confirm-overlay">
    <div class="del-confirm-box ap-modal-box">
        <div class="ap-modal-header">
            <div class="ap-modal-header-text">
                <h2 class="del-confirm-title" id="waQrScanTitle">Escanea el código QR</h2>
                <p class="del-confirm-desc">
                    Abre WhatsApp en tu teléfono → Ajustes → Dispositivos vinculados → Vincular un dispositivo.
                </p>
            </div>
            <button type="button" class="table-users-manager-action-btn cancel"
                id="closeWhatsappQrScanModal">✕</button>
        </div>

        <div class="ap-modal-body"
            style="display:flex; flex-direction:column; align-items:center; gap:14px; padding:10px 0 18px; min-height:260px; justify-content:center;">

            <div id="waQrScanLoading" style="text-align:center;">
                <p style="color:#6b7280; font-size:13px;">Generando código QR…</p>
            </div>

            <img id="waQrScanImage" src="" alt="Código QR de WhatsApp"
                style="display:none; width:240px; height:240px; border:1px solid #e5e7eb; border-radius:10px; background:#fff;">

            <div id="waQrScanSuccess" style="display:none; text-align:center;">
                <p style="color:#3cbe40; font-weight:600; font-size:14px; margin:0;">✓ Conectado correctamente</p>
                <p style="color:#6b7280; font-size:12px; margin-top:6px;">Esta ventana se cerrará automáticamente…
                </p>
            </div>

            <p id="waQrScanError" style="display:none; color:#dc2626; font-size:13px; text-align:center;"></p>
        </div>

        <div class="ap-modal-footer">
            <button type="button" class="button-secondary size-adjustment"
                id="closeWhatsappQrScanModalBtn">Cerrar</button>
        </div>
    </div>
</div>
