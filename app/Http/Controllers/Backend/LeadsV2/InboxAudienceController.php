<?php

namespace App\Http\Controllers\Backend\LeadsV2;

use App\Http\Controllers\Controller;
use App\Models\Audience;
use App\Models\AudienceMember;
use App\Models\Lead;
use App\Services\AudienceBuilder;
use App\Services\AudienceMembership;
use App\Support\SapAudiencesUi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * «Agregar a audiencia…» del Inbox de correo / Inbox de entrada v2 (InboxCorreo-vista / InboxEntrada-vista, diálogo
 * «¿A qué audiencia?»). Solo audiencias personalizadas (type manual) aceptan miembros; las dinámicas se listan
 * marcadas accepts:false. Los leads cuentan solo si están en la bandeja ({box}) que los manda (Lead::inbox).
 * Rutas: routes/erp/leads-v2-inbox-audience.php (sap.audiences:inbox).
 */
class InboxAudienceController extends Controller
{
    private const BOXES = [Lead::INBOX_ENTRADA, Lead::INBOX_CORREO];

    /** GET opciones: ?box=&q=&lead_ids[]= → leads (chips del diálogo) + audiencias (manuales primero). */
    public function options(Request $request): JsonResponse
    {
        $data = $request->validate([
            'box'        => ['nullable', 'in:' . implode(',', self::BOXES)],
            'q'          => ['nullable', 'string', 'max:150'],
            'lead_ids'   => ['nullable', 'array', 'max:500'],
            'lead_ids.*' => ['integer'],
        ]);
        $box = $data['box'] ?? Lead::INBOX_ENTRADA;
        $ids = $this->visibleIds($box, $data['lead_ids'] ?? []);

        $leads = Lead::query()->whereIn('id', $ids)->get(['id', 'contact_name', 'contact_phone', 'contact_email', 'contact_company'])->keyBy('id');
        $leadRows = collect($ids)->map(fn ($id) => $leads->get($id))->filter()->map(fn (Lead $l) => [
            'id'      => $l->id,
            'name'    => $l->display_name,
            'ini'     => InboxDataController::initials($l->display_name),
            'email'   => $l->contact_email ?: null,
            'company' => $l->contact_company ?: null,
        ])->values()->all();

        $q = trim((string) ($data['q'] ?? ''));
        $audiences = Audience::query()
            ->with('creator:id,first_name,last_name')
            ->withCount('members')
            ->when($q !== '', fn ($w) => $w->where('name', 'like', '%' . addcslashes($q, '%_\\') . '%'))
            ->orderByRaw('CASE WHEN type = ? THEN 0 ELSE 1 END', [Audience::TYPE_MANUAL])
            ->orderBy('name')
            ->limit(200)
            ->get();

        $manualIds = $audiences->filter->isManual()->pluck('id')->all();
        $sources = $manualIds
            ? AudienceMember::query()->whereIn('audience_id', $manualIds)->select('audience_id', 'source')->distinct()->get()->groupBy('audience_id')
            : collect();
        $has = $manualIds && $ids
            ? AudienceMember::query()->whereIn('audience_id', $manualIds)->whereIn('lead_id', $ids)->get(['audience_id', 'lead_id'])->groupBy('audience_id')
            : collect();

        $rows = $audiences->map(function (Audience $a) use ($sources, $has) {
            $manual = $a->isManual();
            $by = $a->creator ? trim($a->creator->first_name . ' ' . $a->creator->last_name) : '';

            return [
                'id'      => $a->id,
                'name'    => $a->name,
                'accepts' => $manual,
                'tipo'    => $manual ? 'Personalizada' : 'Dinámica',
                'by'      => $by !== '' ? $by : null,
                'origen'  => $manual ? $this->origin($sources->get($a->id)) : '—',
                'members' => $manual ? (int) $a->members_count : $a->last_count,
                'has'     => $manual ? $has->get($a->id, collect())->pluck('lead_id')->map(fn ($v) => (int) $v)->values()->all() : [],
                'url'     => $this->audienceUrl($a),
            ];
        })->values()->all();

        return response()->json(['leads' => $leadRows, 'audiences' => $rows, 'hub' => $this->hubUrl()]);
    }

    /** GET audiencias del lead (tarjeta «Audiencias» de la Ficha): personalizadas donde es miembro + dinámicas cuyas reglas cumple hoy. */
    public function lead(Request $request, int $lead, AudienceBuilder $builder): JsonResponse
    {
        $data = $request->validate(['box' => ['nullable', 'in:' . implode(',', self::BOXES)]]);
        abort_unless($this->visibleIds($data['box'] ?? Lead::INBOX_ENTRADA, [$lead]), 404);

        $manual = AudienceMember::query()->where('lead_id', $lead)->pluck('audience_id')->map(fn ($v) => (int) $v)->all();
        $rows = Audience::query()->orderBy('name')->get()
            ->filter(function (Audience $a) use ($manual, $lead, $builder) {
                if ($a->isManual()) {
                    return in_array((int) $a->id, $manual, true);
                }

                // Una regla dañada no debe tumbar la tarjeta: se reporta y esa audiencia se omite.
                return rescue(fn () => (bool) $builder->leadQuery($a->spec())?->where('leads.id', $lead)->exists(), false);
            })
            ->sortBy(fn (Audience $a) => $a->isManual() ? 0 : 1)
            ->map(fn (Audience $a) => [
                'id'   => $a->id,
                'name' => $a->name,
                'tipo' => $a->isManual() ? 'Personalizada' : 'Dinámica',
                'url'  => $this->audienceUrl($a),
            ])->values()->all();

        return response()->json(['lead' => $lead, 'audiences' => $rows]);
    }

    /** POST agregar: {lead_ids[], box, audience_id? | new_name (+ new_description)}. */
    public function add(Request $request): JsonResponse
    {
        $data = $request->validate([
            'box'             => ['required', 'in:' . implode(',', self::BOXES)],
            'lead_ids'        => ['required', 'array', 'min:1', 'max:500'],
            'lead_ids.*'      => ['integer'],
            'audience_id'     => ['nullable', 'integer'],
            'new_name'        => ['nullable', 'string', 'max:150'],
            'new_description' => ['nullable', 'string', 'max:1000'],
        ], [
            'lead_ids.required' => 'Marca al menos un lead',
            'lead_ids.min'      => 'Marca al menos un lead',
            'new_name.max'      => 'El nombre admite hasta 150 caracteres.',
        ]);
        $box = $data['box'];
        $asked = array_values(array_unique(array_map('intval', $data['lead_ids'])));
        $ids = $this->visibleIds($box, $asked);
        $hidden = count($asked) - count($ids);
        $user = $request->user();

        if (! $ids) {
            return $this->fail('lead_ids', 'Ninguno de los leads marcados está en esta bandeja.');
        }

        $isNew = ! array_key_exists('audience_id', $data) || $data['audience_id'] === null;
        if ($isNew) {
            $name = trim((string) ($data['new_name'] ?? ''));
            if ($name === '') {
                return $this->fail('new_name', 'Escribe el nombre de la nueva audiencia.');
            }
            if (! $user || ! $user->hasPermission('audiences', 'create')) {
                return response()->json(['ok' => false, 'message' => 'No tienes permiso para crear audiencias.'], 403);
            }
            if ($this->nameTaken($name)) {
                return $this->fail('new_name', 'Ya existe una audiencia con ese nombre: elígela en «Audiencia existente».');
            }

            [$audience, $res] = DB::transaction(function () use ($name, $data, $user, $ids, $box) {
                $a = Audience::create([
                    'name'        => $name,
                    'description' => trim((string) ($data['new_description'] ?? '')) ?: null,
                    'type'        => Audience::TYPE_MANUAL,
                    'entity'      => 'leads',
                    'match'       => 'all',
                    'rules'       => [],
                    'created_by'  => $user?->id,
                ]);

                return [$a, AudienceMembership::add($a, $ids, 'inbox_' . $box, $user)];
            });
            $total = $audience->members()->count();
            $n = (int) $res['added'];

            return $this->done($audience, $res, $hidden, 'Audiencia personalizada «' . $audience->name . '» creada con ' . $n . ($n === 1 ? ' miembro' : ' miembros'), $total);
        }

        $audience = Audience::find((int) $data['audience_id']);
        if (! $audience) {
            return $this->fail('audience_id', 'La audiencia ya no existe: elige otra o crea una nueva.');
        }
        if (! $audience->isManual()) {
            return $this->fail('audience_id', '«' . $audience->name . '» es dinámica: sus miembros salen de reglas. Elige una personalizada o crea una nueva.');
        }

        try {
            $res = AudienceMembership::add($audience, $ids, 'inbox_' . $box, $user);
        } catch (\DomainException $e) {
            return $this->fail('audience_id', '«' . $audience->name . '» es dinámica: sus miembros salen de reglas. Elige una personalizada o crea una nueva.');
        }

        $added = (int) $res['added'];
        $already = (int) $res['already'];
        if ($added === 0 && $already > 0) {
            return $this->fail('audience_id', 'No hay nada que agregar: ' . (count($ids) === 1 ? 'el lead ya es miembro.' : 'todos ya son miembros.'));
        }

        $total = $audience->members()->count();
        $who = $added === 1 && count($ids) === 1
            ? Lead::whereKey($ids[0])->first()?->display_name . ' agregado'
            : $added . ($added === 1 ? ' lead agregado' : ' leads agregados');
        $msg = $who . ' a «' . $audience->name . '» · ahora tiene ' . $total . ($total === 1 ? ' miembro' : ' miembros')
            . ($already ? ' · ' . $already . ' ya estaba' . ($already === 1 ? '' : 'n') : '');

        return $this->done($audience, $res, $hidden, $msg, $total);
    }

    // ── apoyo ───────────────────────────────────────────────────────────

    /** Ids (en el orden pedido) de los leads que el usuario ve en esa bandeja. */
    private function visibleIds(string $box, array $asked): array
    {
        $asked = array_values(array_unique(array_filter(array_map('intval', $asked))));
        if (! $asked) {
            return [];
        }
        $ok = Lead::query()->inbox($box)->whereIn('id', $asked)->pluck('id')->map(fn ($v) => (int) $v)->all();

        return array_values(array_intersect($asked, $ok));
    }

    private function nameTaken(string $name): bool
    {
        $key = $this->norm($name);

        return Audience::query()->pluck('name')->contains(fn ($n) => $this->norm((string) $n) === $key);
    }

    private function norm(string $s): string
    {
        return Str::lower(trim(preg_replace('/\s+/u', ' ', Str::ascii($s))));
    }

    /** Origen de una personalizada: la bandeja de sus miembros, «Mixta» si vienen de varias, «—» sin miembros. */
    private function origin($rows): string
    {
        $src = collect($rows)->pluck('source')->filter()->unique()->values();
        if ($src->isEmpty()) {
            return '—';
        }

        return $src->count() > 1 ? 'Mixta' : (AudienceMember::SOURCES[$src->first()] ?? 'Mixta');
    }

    private function hubUrl(): ?string
    {
        if (SapAudiencesUi::enabled() && Route::has('admin.audiences-v2.index')) {
            return route('admin.audiences-v2.index');
        }

        return Route::has('admin.audiences.index') ? route('admin.audiences.index') : null;
    }

    private function audienceUrl(Audience $a): ?string
    {
        if (SapAudiencesUi::enabled() && Route::has('admin.audiences-v2.show')) {
            return route('admin.audiences-v2.show', $a);
        }

        return Route::has('admin.audiences.show') ? route('admin.audiences.show', $a) : null;
    }

    private function fail(string $field, string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message, 'errors' => [$field => [$message]]], 422);
    }

    private function done(Audience $a, array $res, int $hidden, string $message, int $total): JsonResponse
    {
        return response()->json([
            'ok'       => true,
            'message'  => $message,
            'added'    => (int) ($res['added'] ?? 0),
            'already'  => (int) ($res['already'] ?? 0),
            'skipped'  => (int) ($res['skipped'] ?? 0) + $hidden,
            'audience' => ['id' => $a->id, 'name' => $a->name, 'members' => $total, 'url' => $this->audienceUrl($a)],
            'hub'      => $this->hubUrl(),
        ]);
    }
}
