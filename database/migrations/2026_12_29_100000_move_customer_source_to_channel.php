<?php

use App\Support\ClientCatalogs;
use App\Support\EditableOptions;
use App\Support\TrafficChannel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * «¿Cómo nos conoció?» se une a «Llegó por»: pasan las opciones que agregó el equipo y el dato de cada cliente que no
 * tenía «Llegó por». Lo que ya tenía dato no cambia, y `customers.source` se conserva tal cual.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('customers', 'channel')) {
            return;
        }

        $map = [];
        foreach (array_keys(ClientCatalogs::SOURCE) as $source) {
            $map[$source] = TrafficChannel::fromSource($source); // «admin» no dice por dónde llegó: queda sin dato
        }
        foreach (array_diff_key(EditableOptions::merge(ClientCatalogs::SOURCES_KEY, []), ClientCatalogs::SOURCE) as $source => $name) {
            $same = array_filter(TrafficChannel::all(), fn ($label) => Str::slug($label) === Str::slug($name));
            $map[$source] = $same ? array_key_first($same) : TrafficChannel::saveOption(null, $name);
        }

        foreach (array_filter($map) as $source => $channel) {
            $values = [(string) $source];
            foreach (['whatsapp', 'formulario', 'correo'] as $lead) {
                if (ClientCatalogs::sourceKey('lead:' . $lead) === $source) {
                    $values[] = 'lead:' . $lead;
                }
            }
            DB::table('customers')->whereIn('source', $values)->where(fn ($q) => $q->whereNull('channel')->orWhere('channel', ''))
                ->update(['channel' => $channel]);
        }
    }

    public function down(): void
    {
        // Nada que deshacer: `source` no se modificó.
    }
};
