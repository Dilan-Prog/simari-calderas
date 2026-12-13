<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Borrador de un producto existente como versión aparte (ficha v2, fase 6).
 * payload = { entries: [[nombre, valor], ...] (lo que la ficha manda a update, sin archivos),
 *             state: { ... } (estado de la pantalla para retomarlo: campos, F4, specs, FAQ) }.
 */
class ProductDraft extends Model
{
    protected $table = 'product_drafts';

    protected $fillable = ['product_id', 'user_id', 'payload', 'base_updated_at'];

    protected $casts = [
        'payload'         => 'array',
        'base_updated_at' => 'datetime',
    ];

    public function product()
    {
        return $this->belongsTo(Products::class, 'product_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function userName(): string
    {
        $u = $this->user;

        return $u ? trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) : '';
    }

    /** Lo que el borrador manda a update(), ya anidado (spec_key[], faq_items[0][question], …). */
    public function requestInput(): array
    {
        $pairs = [];
        foreach ((array) ($this->payload['entries'] ?? []) as $e) {
            if (!is_array($e) || count($e) < 2 || !is_string($e[0])) {
                continue;
            }
            if (in_array($e[0], ['_token', '_method', 'expected_updated_at'], true)) {
                continue;
            }
            $pairs[] = rawurlencode($e[0]) . '=' . rawurlencode((string) $e[1]);
        }
        $out = [];
        parse_str(implode('&', $pairs), $out);

        return $out;
    }
}
