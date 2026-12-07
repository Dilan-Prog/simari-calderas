<?php

namespace App\Models\Mail;

use Illuminate\Database\Eloquent\Model;

/**
 * Regla de clasificación: si se cumplen TODAS las condiciones se aplican las
 * acciones (etiquetar, categoría, asignar, ligar cliente/proveedor, marcar
 * leído, destacar, no crear lead). Ver App\Services\Mail\MailRuleEngine.
 */
class EmailRule extends Model
{
    public const FIELDS = ['from' => 'Remitente', 'from_domain' => 'Dominio del remitente', 'to' => 'Destinatario', 'subject' => 'Asunto', 'body' => 'Contenido'];

    public const OPS = ['contains' => 'contiene', 'equals' => 'es igual a', 'ends_with' => 'termina en', 'starts_with' => 'empieza con'];

    public const ACTIONS = [
        'label' => 'Agregar etiqueta', 'category' => 'Clasificar como', 'assign' => 'Asignar a',
        'mark_read' => 'Marcar como leído', 'star' => 'Destacar', 'ignore_intake' => 'No crear lead/tarea',
        'link_customer' => 'Ligar a cliente', 'link_supplier' => 'Ligar a proveedor',
    ];

    protected $fillable = ['name', 'is_active', 'priority', 'stop_processing', 'conditions', 'actions'];

    protected $casts = [
        'is_active'       => 'boolean',
        'stop_processing' => 'boolean',
        'priority'        => 'integer',
        'conditions'      => 'array',
        'actions'         => 'array',
    ];
}
