<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Llegó por»: se registran también las visitas sin anuncio (Google orgánico, redes, otro sitio, directo) y el canal
 * pasa al lead y al cliente, donde también se puede corregir a mano. Los campos de anuncio de ad_visits (gclid, utm_*, landing_url) siguen siendo solo del anuncio.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ad_visits', 'channel')) {
            Schema::table('ad_visits', function (Blueprint $table) {
                // Folio corto que viaja en el mensaje de WhatsApp («Ref: WEB-7K3P9A») y liga el chat con la visita.
                $table->string('ref', 12)->nullable()->unique();
                $table->string('first_channel', 30)->nullable();
                $table->string('first_referrer', 191)->nullable();
                $table->string('first_page_url', 500)->nullable();
                $table->string('channel', 30)->nullable()->index();
                $table->string('referrer', 191)->nullable();
                $table->string('page_url', 500)->nullable();
                // Clics de otras redes: {fbclid: {value, at}, ttclid, msclkid, li_fat_id}
                $table->json('click_ids')->nullable();
                // Fecha del clic de anuncio: last_seen_at ahora también avanza con visitas sin anuncio.
                $table->timestamp('first_ad_click_at')->nullable();
                $table->timestamp('ad_click_at')->nullable();
            });

            // Todo lo registrado antes llegó con parámetros de campaña.
            $this->backfill('ad_visits', ['channel' => '', 'first_channel' => 'first_']);
            DB::table('ad_visits')->update(['first_ad_click_at' => DB::raw('first_seen_at'), 'ad_click_at' => DB::raw('last_seen_at')]);
        }

        if (! Schema::hasColumn('leads', 'channel')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->string('first_channel', 30)->nullable();
                $table->string('channel', 30)->nullable()->index();
                $table->string('channel_referrer', 191)->nullable();
                $table->string('channel_page', 500)->nullable();
                $table->json('click_ids')->nullable();
                // Corregido por una persona: el registro automático ya no lo cambia.
                $table->boolean('channel_manual')->default(false);
            });

            $this->backfill('leads', ['channel' => '']);
        }

        if (! Schema::hasColumn('customers', 'channel')) {
            Schema::table('customers', function (Blueprint $table) {
                // Copia propia: las visitas se borran a los 90 días sin actividad.
                $table->string('channel', 30)->nullable()->index();
                $table->string('channel_referrer', 191)->nullable();
                $table->string('channel_page', 500)->nullable();
                $table->string('channel_campaign', 191)->nullable();
                $table->json('click_ids')->nullable();
                $table->boolean('channel_manual')->default(false);
                $table->unsignedBigInteger('channel_lead_id')->nullable();
            });

            // Clientes que ya venían de un lead con anuncio: el origen del lead más antiguo.
            DB::table('leads')->whereNotNull('customer_id')->whereNotNull('channel')->orderBy('id')
                ->select('id', 'customer_id', 'channel', 'utm_campaign')->each(function ($lead) {
                    DB::table('customers')->where('id', $lead->customer_id)->whereNull('channel')->update([
                        'channel' => $lead->channel, 'channel_lead_id' => $lead->id,
                        'channel_campaign' => $lead->utm_campaign ? mb_substr($lead->utm_campaign, 0, 191) : null,
                    ]);
                });
        }

        Cache::forget('traffic_channel.ready');
    }

    /** @param array<string,string> $columns columna de canal => prefijo de sus campos de anuncio */
    private function backfill(string $table, array $columns): void
    {
        foreach ($columns as $column => $p) {
            DB::table($table)->whereNull($column)
                ->where(fn ($q) => $q->whereNotNull("{$p}gclid")->orWhereNotNull("{$p}gbraid")->orWhereNotNull("{$p}wbraid")
                    ->orWhere(fn ($w) => $w->where("{$p}utm_source", 'google')->whereIn("{$p}utm_medium", ['cpc', 'ppc', 'paid'])))
                ->update([$column => 'google_ads']);
            DB::table($table)->whereNull($column)
                ->where("{$p}utm_source", 'google')->where("{$p}utm_medium", 'organic')->update([$column => 'google_organico']);
            $social = ['facebook', 'fb', 'instagram', 'ig', 'tiktok', 'linkedin'];
            DB::table($table)->whereNull($column)->whereIn("{$p}utm_source", $social)
                ->whereIn("{$p}utm_medium", ['cpc', 'ppc', 'paid', 'paid_social', 'paidsocial'])->update([$column => 'redes_ads']);
            DB::table($table)->whereNull($column)->whereIn("{$p}utm_source", $social)->update([$column => 'redes']);
            DB::table($table)->whereNull($column)
                ->where(fn ($q) => $q->whereNotNull("{$p}utm_source")->orWhereNotNull("{$p}utm_campaign"))->update([$column => 'campana']);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('customers', 'channel')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropIndex(['channel']);
                $table->dropColumn(['channel', 'channel_referrer', 'channel_page', 'channel_campaign', 'click_ids', 'channel_manual', 'channel_lead_id']);
            });
        }
        if (Schema::hasColumn('leads', 'channel')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->dropIndex(['channel']);
                $table->dropColumn(['first_channel', 'channel', 'channel_referrer', 'channel_page', 'click_ids', 'channel_manual']);
            });
        }
        if (Schema::hasColumn('ad_visits', 'channel')) {
            Schema::table('ad_visits', function (Blueprint $table) {
                $table->dropUnique(['ref']);
                $table->dropIndex(['channel']);
                $table->dropColumn(['ref', 'first_channel', 'first_referrer', 'first_page_url', 'channel', 'referrer', 'page_url', 'click_ids', 'first_ad_click_at', 'ad_click_at']);
            });
        }
        Cache::forget('traffic_channel.ready');
    }
};
