@extends('admin.layouts.master')
@section('title', 'Gestión de correos - Admin')
@push('styles')
    @vite(['resources/css/admin/pages/erp-core.css'])
@endpush
@section('content')
    <div class="erp-page">
        <div class="erp-page-head">
            <div>
                <h1 class="erp-title">Gestión de correos</h1>
                <p class="erp-subtitle">Lee, responde y organiza el correo del equipo de ventas sin salir del sistema.</p>
            </div>
        </div>
        <div class="erp-card">
            <div class="erp-card-body" style="text-align:center; padding: 40px 20px;">
                <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#f97316" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                <h2 class="erp-card-title" style="font-size:17px; margin-top:10px;">Aún no hay un buzón conectado</h2>
                <p class="erp-card-sub" style="max-width: 520px; margin: 6px auto 16px; font-size: 13px;">
                    Para ver aquí los correos (bandeja de entrada, enviados, borradores y carpetas) hay que conectar el buzón de Hostinger
                    con sus datos IMAP/SMTP en <b>Integraciones → Correo → Buzón (IMAP)</b>. La primera sincronización importa los correos automáticamente.
                </p>
                @if ($canConfigure && $integrationsUrl)
                    <a class="erp-btn erp-btn--primary" href="{{ $integrationsUrl }}">Configurar buzón en Integraciones</a>
                @else
                    <p class="erp-card-sub">Pide a un administrador que configure el buzón en Integraciones.</p>
                @endif
            </div>
        </div>
    </div>
@endsection
