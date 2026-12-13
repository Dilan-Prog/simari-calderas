<?php

namespace App\Http\Controllers\Backend\PipelinesV2;

use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\WhatsappConversation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Pipelines v2 — catálogos y cifras compartidas por la hoja, la ficha, las ayudas F4 y el diálogo Eliminar.
 * Las cifras siguen la misma cuenta que PipelineController::index (clásico): negocios = negocios vivos de
 * cada etapa (conversaciones en los pipelines de Chats); valor ponderado = monto × probabilidad, ganada al
 * 100 % y perdida en 0. Las 3 plantillas son las de resources/js/admin/pipelines-index.js (TEMPLATES).
 */
class PipelineCatalog
{
    public const CHANNELS = [Pipeline::CHANNEL_DEALS => 'Negocios', Pipeline::CHANNEL_WHATSAPP => 'Chats'];

    /** Tipo de cierre: [etiqueta, tono]. */
    public const KINDS = ['open' => ['Abierta', 'neu'], 'won' => ['Ganada', 'ok'], 'lost' => ['Perdida', 'bad']];

    /** Campos del negocio que una etapa puede exigir para entrar (DealService::moveStage valida estos). */
    public const REQUIRED_FIELDS = [
        'amount' => 'Monto',
        'expected_close_date' => 'Fecha estimada de cierre',
        'owner_id' => 'Responsable',
        'customer_id' => 'Cliente',
        'source' => 'Origen',
        'contact_id' => 'Contacto',
    ];

    public const TONES = [
        'ok' => ['#15803d', '#e6f4ea', '#16a34a'], 'bad' => ['#b91c1c', '#fde8e8', '#dc2626'], 'warn' => ['#a16207', '#fef3c7', '#f59e0b'],
        'info' => ['#1d4ed8', '#e8effd', '#2563eb'], 'neu' => ['#4b5563', '#f0f1f3', '#9ca3af'], 'brand' => ['#c2410c', '#ffedd5', '#f97316'],
    ];

    /** Plantillas existentes (pipelines-index.js): [nombre, probabilidad, open|won|lost]. */
    public const TEMPLATES = [
        'ventas-b2b' => [
            'name' => 'Ventas B2B clásico', 'channel' => 'deals',
            'desc' => 'Cuatro etapas de avance más cierre ganado y perdido. El punto de partida seguro.',
            'stages' => [['Prospecto', 0, 'open'], ['Calificado', 25, 'open'], ['Cotizado', 50, 'open'], ['Negociación', 75, 'open'], ['Venta cerrada', 100, 'won'], ['Venta perdida', 0, 'lost']],
        ],
        'proyecto-visita' => [
            'name' => 'Proyecto con visita técnica', 'channel' => 'deals',
            'desc' => 'Para ticket alto: levantamiento en sitio, dictamen y propuesta formal.',
            'stages' => [['Levantamiento', 5, 'open'], ['Visita técnica', 20, 'open'], ['Propuesta técnica', 45, 'open'], ['Negociación', 70, 'open'], ['Adjudicado', 100, 'won'], ['Declinado', 0, 'lost']],
        ],
        'chats-entrantes' => [
            'name' => 'Chats entrantes', 'channel' => 'whatsapp',
            'desc' => 'Embudo corto para WhatsApp: calificar rápido y cerrar o descartar.',
            'stages' => [['Prospectos', 0, 'open'], ['Conversando', 20, 'open'], ['Cotización enviada', 50, 'open'], ['Ventas cerradas', 100, 'won'], ['Sin interés', 0, 'lost']],
        ],
    ];

    public static function channelLabel(?string $channel): string
    {
        return self::CHANNELS[$channel] ?? (string) $channel;
    }

    public static function kindOf(PipelineStage|array $s): string
    {
        $won = is_array($s) ? ! empty($s['is_won']) : $s->is_won;
        $lost = is_array($s) ? ! empty($s['is_lost']) : $s->is_lost;

        return $won ? 'won' : ($lost ? 'lost' : 'open');
    }

    /** Etapas de una plantilla en la forma del editor de la ficha. */
    public static function templateStages(string $key): array
    {
        $tpl = self::TEMPLATES[$key] ?? null;
        if (! $tpl) {
            return [];
        }

        return array_map(fn ($s) => [
            'id' => null, 'name' => $s[0], 'probability' => $s[1], 'kind' => $s[2], 'wip_limit' => null, 'required_fields' => [], 'deals' => 0,
        ], $tpl['stages']);
    }

    public static function money(float $value): string
    {
        return '$' . number_format(round($value), 0, '.', ',');
    }

    /** «$3.34 M» como el KPI del diseño (debajo del millón, el monto completo). */
    public static function moneyCompact(float $value): string
    {
        if (abs($value) >= 1000000) {
            return '$' . number_format($value / 1000000, 2, '.', ',') . ' M';
        }

        return self::money($value);
    }

    public static function showUrl(int|string $id, array $q = []): string
    {
        $url = rtrim(route('admin.pipelines-v2.index'), '/') . '/' . $id;

        return $q ? $url . '?' . http_build_query($q) : $url;
    }

    public static function kanbanUrl(Pipeline $p): ?string
    {
        if ($p->channel !== Pipeline::CHANNEL_DEALS) {
            return null;
        }

        return Route::has('admin.deals-v2.index')
            ? route('admin.deals-v2.index', ['pipeline_id' => $p->id])
            : route('admin.deals.index', ['pipeline_id' => $p->id]);
    }

    /**
     * Cifras por etapa y por pipeline. Devuelve [pipelineId => ['stages' => n, 'deals' => n, 'weighted' => float,
     * 'stage' => [stageId => ['count' => n, 'amount' => float, 'weighted' => float]]]].
     *
     * @param  Collection<int, Pipeline>  $pipelines  con la relación stages cargada
     */
    public static function stats(Collection $pipelines): array
    {
        $stageIds = $pipelines->flatMap(fn ($p) => $p->stages->pluck('id'))->all();
        $deals = $stageIds ? Deal::query()->whereIn('pipeline_stage_id', $stageIds)
            ->selectRaw('pipeline_stage_id, COUNT(*) AS c, COALESCE(SUM(amount), 0) AS s')
            ->groupBy('pipeline_stage_id')->get()->keyBy('pipeline_stage_id') : collect();
        $chats = $stageIds ? WhatsappConversation::query()->whereIn('pipeline_stage_id', $stageIds)
            ->selectRaw('pipeline_stage_id, COUNT(*) AS c')->groupBy('pipeline_stage_id')->pluck('c', 'pipeline_stage_id') : collect();

        $out = [];
        foreach ($pipelines as $p) {
            $isChat = $p->channel === Pipeline::CHANNEL_WHATSAPP;
            $row = ['stages' => $p->stages->count(), 'deals' => 0, 'weighted' => 0.0, 'amount' => 0.0, 'stage' => []];
            foreach ($p->stages as $s) {
                $count = $isChat ? (int) ($chats[$s->id] ?? 0) : (int) ($deals[$s->id]->c ?? 0);
                $amount = $isChat ? 0.0 : (float) ($deals[$s->id]->s ?? 0);
                $weighted = $s->is_lost ? 0.0 : ($s->is_won ? $amount : $amount * ((int) $s->probability) / 100);
                $row['stage'][$s->id] = ['count' => $count, 'amount' => $amount, 'weighted' => $weighted];
                $row['deals'] += $count;
                $row['amount'] += $amount;
                $row['weighted'] += $weighted;
            }
            $out[$p->id] = $row;
        }

        return $out;
    }

    /** KPIs del diseño (M.kpis): etapas configuradas, negocios en curso y valor ponderado, sobre todos los pipelines. */
    public static function kpis(array $stats): array
    {
        $stages = array_sum(array_column($stats, 'stages'));
        $deals = array_sum(array_column($stats, 'deals'));
        $weighted = array_sum(array_column($stats, 'weighted'));

        return [
            ['key' => 'stages', 'label' => 'ETAPAS CONFIGURADAS', 'value' => $stages, 'display' => number_format($stages), 'sub' => 'En todos los embudos', 'color' => null, 'query' => new \stdClass()],
            ['key' => 'deals', 'label' => 'NEGOCIOS EN CURSO', 'value' => $deals, 'display' => number_format($deals), 'sub' => 'Asignados a una etapa', 'color' => '#1d4ed8', 'query' => ['est' => 'on']],
            ['key' => 'weighted', 'label' => 'VALOR PONDERADO', 'value' => round($weighted, 2), 'display' => self::moneyCompact($weighted), 'sub' => 'Suma de embudos', 'color' => '#15803d', 'query' => ['channel' => 'deals']],
        ];
    }

    /** Búsqueda sin acentos ni mayúsculas. */
    public static function norm(?string $s): string
    {
        return mb_strtolower(Str::ascii((string) $s));
    }

    /** Nombre ocupado por otro pipeline (sin distinguir mayúsculas ni espacios de más). */
    public static function nameTaken(string $name, ?int $exceptId = null): bool
    {
        $n = self::norm(trim($name));

        return Pipeline::query()->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->pluck('name')
            ->contains(fn ($x) => self::norm(trim($x)) === $n);
    }
}
