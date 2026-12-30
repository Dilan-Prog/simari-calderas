{{-- Plantillas de los diálogos de la ficha (los abre clients-ficha.js con SAP.dialog.open). --}}
@php
    $pv = $data['preview'] ?? null;
@endphp

{{-- Vista previa · Portal del cliente (diseño §3.13) --}}
@if ($pv)
<template id="clfTplPreview">
    <div class="clf-pv">
        <div class="clf-pv__stage">
            <div class="clf-pv__win">
                <div class="clf-pv__bar"><span class="clf-pv__b"></span><span class="clf-pv__b"></span><span class="clf-pv__url">equiterm.mx/portal</span></div>
                <div class="clf-pv__body">
                    <img src="{{ asset('images/logo/logo_SVG.svg') }}" alt="Equiterm Industries" class="clf-pv__logo" onerror="this.style.display='none'">
                    <span class="clf-pv__eyebrow">{{ $pv['eyebrow'] }}</span>
                    <span class="clf-pv__title">{{ $pv['title'] }}</span>
                    <span class="clf-pv__text">Consulta tus cotizaciones, pedidos, servicios y análisis de agua.</span>
                    <div class="clf-pv__cards">
                        @foreach ($pv['cards'] as [$t, $s, $tint])
                            <div class="clf-pv__card"><span class="clf-pv__tint" style="background: {{ $tint }}"></span><span class="clf-pv__ct">{{ $t }}</span><span class="clf-pv__cs">{{ $s }}</span></div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
@endif

{{-- Contacto (alta / edición) --}}
<template id="clfTplContact">
    <form class="clf-dlgform" novalidate onsubmit="return false">
        <label class="clf-f is-full"><span class="clf-f__l"><span class="clf-f__lt">Nombre<span class="clf-f__req"> *</span></span></span>
            <input class="fld clf-in" name="name" maxlength="150" autofocus><span class="clf-f__msg" data-msg="name" hidden></span></label>
        <label class="clf-f is-full"><span class="clf-f__l"><span class="clf-f__lt">Cargo</span><span class="clf-f__opt">(opcional)</span></span>
            <input class="fld clf-in" name="position" maxlength="100" placeholder="Compras, Jefe de mantenimiento…"><span class="clf-f__msg" data-msg="position" hidden></span></label>
        <label class="clf-f"><span class="clf-f__l"><span class="clf-f__lt">Correo</span><span class="clf-f__opt">(opcional)</span></span>
            <input class="fld clf-in" name="email" maxlength="150"><span class="clf-f__msg" data-msg="email" hidden></span></label>
        <label class="clf-f"><span class="clf-f__l"><span class="clf-f__lt">Teléfono</span><span class="clf-f__opt">(opcional)</span></span>
            <input class="fld clf-in" name="phone" maxlength="30"><span class="clf-f__msg" data-msg="phone" hidden></span></label>
        <label class="clf-f is-full clf-check"><input type="checkbox" name="is_primary" value="1"> <span>Principal · sus datos pasan a Nombre completo, Email y Teléfono del cliente</span></label>
        <p class="clf-dlgnote" data-primary-note hidden>Es el contacto principal: nombre, correo y teléfono se guardan en el cliente (pestaña General). No se puede eliminar.</p>
    </form>
</template>

{{-- Usuario del portal (alta) --}}
<template id="clfTplPortalUser">
    <form class="clf-dlgform" novalidate onsubmit="return false">
        <label class="clf-f"><span class="clf-f__l"><span class="clf-f__lt">Nombre<span class="clf-f__req"> *</span></span></span>
            <input class="fld clf-in" name="first_name" maxlength="100" autofocus><span class="clf-f__msg" data-msg="first_name" hidden></span></label>
        <label class="clf-f"><span class="clf-f__l"><span class="clf-f__lt">Apellidos</span><span class="clf-f__opt">(opcional)</span></span>
            <input class="fld clf-in" name="last_name" maxlength="100"><span class="clf-f__msg" data-msg="last_name" hidden></span></label>
        <label class="clf-f"><span class="clf-f__l"><span class="clf-f__lt">Correo<span class="clf-f__req"> *</span></span></span>
            <input class="fld clf-in" name="email" maxlength="255"><span class="clf-f__msg" data-msg="email" hidden></span></label>
        <label class="clf-f"><span class="clf-f__l"><span class="clf-f__lt">Teléfono</span><span class="clf-f__opt">(opcional)</span></span>
            <input class="fld clf-in" name="phone" maxlength="30"><span class="clf-f__msg" data-msg="phone" hidden></span></label>
        <label class="clf-f is-full"><span class="clf-f__l"><span class="clf-f__lt">Rol<span class="clf-f__req"> *</span></span></span>
            <select class="fld clf-in" name="role_id" data-roles></select><span class="clf-f__msg" data-msg="role_id" hidden></span></label>
        <label class="clf-f"><span class="clf-f__l"><span class="clf-f__lt">Contraseña<span class="clf-f__req"> *</span></span></span>
            <input class="fld clf-in" type="password" name="password" autocomplete="new-password"><span class="clf-f__msg" data-msg="password" hidden></span></label>
        <label class="clf-f"><span class="clf-f__l"><span class="clf-f__lt">Confirmar contraseña<span class="clf-f__req"> *</span></span></span>
            <input class="fld clf-in" type="password" name="password_confirmation" autocomplete="new-password"></label>
        <p class="clf-dlgnote">Mínimo 8 caracteres. El usuario entra al portal con este correo y contraseña.</p>
    </form>
</template>

{{-- Contraseña del titular del portal --}}
<template id="clfTplPortalPassword">
    <form class="clf-dlgform" novalidate onsubmit="return false">
        <label class="clf-f"><span class="clf-f__l"><span class="clf-f__lt">Nueva contraseña<span class="clf-f__req"> *</span></span></span>
            <input class="fld clf-in" type="password" name="password" autocomplete="new-password"><span class="clf-f__msg" data-msg="password" hidden></span></label>
        <label class="clf-f"><span class="clf-f__l"><span class="clf-f__lt">Confirmar contraseña<span class="clf-f__req"> *</span></span></span>
            <input class="fld clf-in" type="password" name="password_confirmation" autocomplete="new-password"></label>
        <p class="clf-dlgnote" data-portal-note></p>
    </form>
</template>

{{-- Leer constancia SAT (Crear) --}}
<template id="clfTplConstancia">
    <div class="clf-dlgform">
        <p class="clf-dlgnote">Leer constancia SAT: sube el PDF y se llenan los datos fiscales (RFC, razón social y dirección fiscal).</p>
        <label class="clf-drop">
            <input type="file" name="cfdi_pdf" accept="application/pdf,.pdf">
            <span>Elige la Constancia de Situación Fiscal (PDF, máx. 5 MB)</span>
        </label>
        <span class="clf-f__msg" data-msg="cfdi_pdf" hidden></span>
    </div>
</template>
