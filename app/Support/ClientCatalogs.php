<?php

namespace App\Support;

/**
 * Catálogos fijos de Clientes v2 (diseño VentasCRM-clients.dc.html). Las claves son los valores
 * reales de la BD (`customers.status`, `source`, `tipo_persona`, `document_type`); las etiquetas y
 * los tonos son los del diseño. Tonos: ok, bad, warn, info, neu, brand (ver TONES).
 */
class ClientCatalogs
{
    /** [texto, fondo, punto] por tono, literal del diseño. */
    public const TONES = [
        'ok' => ['#15803d', '#e6f4ea', '#16a34a'],
        'bad' => ['#b91c1c', '#fde8e8', '#dc2626'],
        'warn' => ['#a16207', '#fef3c7', '#f59e0b'],
        'info' => ['#1d4ed8', '#e8effd', '#2563eb'],
        'neu' => ['#4b5563', '#f0f1f3', '#9ca3af'],
        'brand' => ['#c2410c', '#ffedd5', '#f97316'],
    ];

    /** status => [etiqueta, tono] */
    public const STATUS = [
        'active' => ['Activo', 'ok'],
        'inactive' => ['Inactivo', 'neu'],
        'suspended' => ['Suspendido', 'bad'],
    ];

    /** source («¿Cómo nos conoció?») => etiqueta. 'campaña' es el valor real de la BD. */
    public const SOURCE = [
        'web' => 'Web',
        'whatsapp' => 'WhatsApp',
        'admin' => 'Admin',
        'correo' => 'Correo',
        'campaña' => 'Campaña',
        'referido' => 'Referido',
    ];

    public const TIPO_PERSONA = [
        'fisica' => 'Física',
        'moral' => 'Moral',
    ];

    public const DOCUMENT = [
        'ine' => 'INE',
        'pasaporte' => 'Pasaporte',
        'curp' => 'CURP',
        'cfdi' => 'CFDI',
    ];

    public static function statusLabel(?string $s): string
    {
        return self::STATUS[$s][0] ?? ($s ?: '—');
    }

    /** @return array{0:string,1:string} [etiqueta, tono] */
    public static function statusChip(?string $s): array
    {
        return self::STATUS[$s] ?? [($s ?: '—'), 'neu'];
    }

    public static function sourceLabel(?string $s): string
    {
        return self::SOURCE[$s] ?? ($s ?: '—');
    }

    /** «CLIENTE · PERSONA MORAL» del encabezado de objeto. */
    public static function eyebrow(?string $tipo): string
    {
        return 'CLIENTE · ' . match ($tipo) { 'fisica' => 'PERSONA FÍSICA', 'moral' => 'PERSONA MORAL', default => 'SIN ESPECIFICAR' };
    }
}
