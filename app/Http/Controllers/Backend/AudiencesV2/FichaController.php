<?php

namespace App\Http\Controllers\Backend\AudiencesV2;

use App\Http\Controllers\Controller;
use App\Models\Audience;
use App\Models\Lead;
use App\Models\User;
use App\Services\AudienceBuilder;
use App\Services\AudienceMembership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Audiencias v2 — Ficha Ver / Crear / Editar (Comunicacion-audiences.dc.html, pantallas ficha, crear y editar).
 * Ver: Resumen, Miembros, Reglas, Registro. Crear / Editar: Datos generales, Origen y canales, Reglas (dinámicas),
 * Miembros (personalizadas: «Agregar desde Inbox…» y Quitar) y Destino (lista de correo).
 * Guardar responde JSON. Las reglas que la pestaña Reglas no sabe pintar se conservan («Otras reglas»).
 */
class FichaController extends Controller
{
    public const IC = [
        'filter' => 'M22 3H2l8 9.46V19l4 2v-8.54L22 3z',
        'info' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01',
        'link' => 'M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71',
        'tree' => 'M20 10a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1h-2.5a1 1 0 0 1-.8-.4l-.9-1.2A1 1 0 0 0 15 3h-2a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1ZM20 21a1 1 0 0 0 1-1v-3a1 1 0 0 0-1-1h-2.9a1 1 0 0 1-.88-.55l-.42-.85a1 1 0 0 0-.92-.6H13a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1ZM3 5a2 2 0 0 0 2 2h3M3 3v13a2 2 0 0 0 2 2h3',
        'msg' => 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
        'history' => 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5M12 7v5l4 2',
        'eye' => 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        'pencil' => 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4',
        'plus' => 'M5 12h14M12 5v14',
    ];

    /** Pestañas del diseño: [slug => [etiqueta, ícono, cuándo]] (ver | edit | rules | manual). */
    public const TABS = [
        'resumen' => ['Resumen', 'info', 'ver'],
        'general' => ['Datos generales', 'info', 'edit'],
        'origen' => ['Origen y canales', 'link', 'edit'],
        'reglas' => ['Reglas', 'filter', 'rules'],
        'miembros' => ['Miembros', 'tree', 'members'],
        'reglasv' => ['Reglas', 'filter', 'ver'],
        'destino' => ['Destino', 'msg', 'edit'],
        'registro' => ['Registro', 'history', 'ver'],
    ];

    public function __construct(private AudienceBuilder $builder)
    {
    }

    public function create(Request $request)
    {
        // M.blank del diseño: personalizada manual, origen Inbox de entrada, sin lista.
        $a = new Audience(['name' => '', 'description' => null, 'type' => Audience::TYPE_MANUAL, 'entity' => 'leads', 'match' => 'all', 'rules' => []]);
        $f = Shape::decode($a);
        $members = [];
        $note = null;
        if ($request->filled('copiar') && ($src = Audience::find((int) $request->query('copiar')))) {
            // Duplicar (M.copy): definición y miembros con «(copia)», sin lista de correo.
            $f = Shape::decode($src, Shape::memberInboxes([$src->id])[$src->id] ?? []);
            $f['name'] = mb_substr((string) $src->name, 0, 142) . ' (copia)';
            if ($src->isManual()) {
                $members = MembersController::payload($src, $this->builder)['rows']->all();
            }
            $note = 'Copia de «' . $src->name . '»: revisa el nombre y guarda. La copia no hereda la lista de correo.';
        } elseif ($request->query('tipo') === 'dinamica') {
            $f['tipo'] = 'dinamica';
            $f['chEnt'] = $f['chCor'] = true;
        }

        return $this->page($a, 'crear', $f, $members, $note, $request);
    }

    public function show(Request $request, Audience $audience)
    {
        return $this->page($audience, 'ver', null, null, null, $request);
    }

    public function edit(Request $request, Audience $audience)
    {
        return $this->page($audience, 'editar', null, null, null, $request);
    }

    // ── Guardar ───────────────────────────────────────────────────────────────

    public function store(Request $request): JsonResponse
    {
        $v = $this->validated($request);
        if ($v instanceof JsonResponse) {
            return $v;
        }
        [$data, $f, $members, $sync, $list] = $v;

        $a = DB::transaction(function () use ($data, $members, $request) {
            $a = Audience::create($data + ['created_by' => $request->user()?->id]);
            if ($a->isManual() && $members) {
                $this->addMembers($a, $members, $request->user());
            }

            return $a;
        });
        $syncMsg = $this->applyDestino($a, $sync, $list);

        return response()->json([
            'ok' => true, 'id' => $a->id, 'name' => $a->name,
            'url' => Shape::showUrl($a->id), 'edit_url' => Shape::showUrl($a->id) . '/editar',
            'message' => 'Se creó la audiencia «' . $a->name . '»' . ($syncMsg ? ' · ' . $syncMsg : ''),
        ]);
    }

    public function update(Request $request, Audience $audience): JsonResponse
    {
        $v = $this->validated($request, $audience);
        if ($v instanceof JsonResponse) {
            return $v;
        }
        [$data, $f, $members, $sync, $list] = $v;

        DB::transaction(function () use ($audience, $data, $members, $request) {
            $wasManual = $audience->isManual();
            $audience->update($data);
            if ($audience->isManual()) {
                $current = $audience->members()->get()->map(fn ($m) => $m->lead_id ? (int) $m->lead_id : -(int) $m->customer_id)->all();
                $gone = array_values(array_diff($current, $members));
                $new = array_values(array_diff($members, $current));
                if ($gone) {
                    AudienceMembership::remove($audience, $gone);
                    AudienceMembership::removeCustomers($audience, array_map(fn ($x) => -$x, $gone));
                }
                if ($new) {
                    $this->addMembers($audience, $new, $request->user());
                }
            } elseif ($wasManual) {
                // Pasó a dinámica: los miembros a mano ya no aplican.
                $audience->members()->delete();
            }
        });
        $audience->refresh();
        Cache::forget('audiences.count.' . $audience->id . '.' . $audience->specHash());
        $syncMsg = $this->applyDestino($audience, $sync, $list);

        return response()->json([
            'ok' => true, 'id' => $audience->id, 'name' => $audience->name,
            'url' => Shape::showUrl($audience->id),
            'message' => 'Se guardó la audiencia «' . $audience->name . '»' . ($syncMsg ? ' · ' . $syncMsg : ''),
        ]);
    }

    /** Miembros del formulario: leads con su id y clientes con el id en negativo. */
    private function addMembers(Audience $a, array $members, ?User $by): void
    {
        AudienceMembership::add($a, array_filter($members, fn ($x) => $x > 0), 'audiencias', $by);
        if ($customers = array_map(fn ($x) => -$x, array_filter($members, fn ($x) => $x < 0))) {
            AudienceMembership::addCustomers($a, $customers, 'audiencias', $by);
        }
    }

    /** Destino: sin sincronizar = se desliga la lista (se conserva); sincronizar = misma lógica que la pantalla clásica. */
    private function applyDestino(Audience $a, bool $sync, string $list): ?string
    {
        if (! $sync) {
            if ($a->email_list_id) {
                DB::table('audiences')->where('id', $a->id)->update(['email_list_id' => null]);

                return 'La lista de correo se desligó y conserva sus miembros';
            }

            return null;
        }
        $r = app(ListController::class)->runSync($a->fresh());

        return $r['message'];
    }

    /**
     * Reglas del diseño (M.validate) con sus textos; responde 422 {message, errors:{campo:[msg]}, tabs:{campo:pestaña}}.
     *
     * @return JsonResponse|array{0: array, 1: array, 2: int[], 3: bool, 4: string}
     */
    private function validated(Request $request, ?Audience $current = null)
    {
        $f = [
            'name' => trim((string) $request->input('name', '')),
            'desc' => trim((string) $request->input('desc', '')),
            'tipo' => $request->input('tipo') === 'dinamica' ? 'dinamica' : 'manual',
            'chEnt' => $request->boolean('chEnt'), 'chCor' => $request->boolean('chCor'), 'chCli' => $request->boolean('chCli'),
            'match' => $request->input('match') === 'any' ? 'any' : 'all',
            'extra' => is_array($request->input('extra')) ? array_values(array_filter($request->input('extra'), 'is_array')) : [],
        ];
        foreach (['rStage', 'rCanal', 'rTag', 'rResp', 'rAct', 'rCli'] as $k) {
            $f[$k] = is_scalar($request->input($k)) ? trim((string) $request->input($k)) : '';
        }
        $members = array_values(array_unique(array_map('intval', array_filter((array) $request->input('members', []), 'is_numeric'))));
        $sync = $request->boolean('sync');
        $list = (string) $request->input('list', '');
        $manual = $f['tipo'] === 'manual';
        $leadRules = $f['rStage'] !== '' || $f['rCanal'] !== '' || $f['rResp'] !== '' || $f['rAct'] !== '' || $f['rCli'] !== '';

        $e = [];
        $add = function (string $k, string $tab, string $msg) use (&$e) {
            $e[$k] ??= ['tab' => $tab, 'msg' => $msg];
        };
        if ($f['name'] === '') {
            $add('name', 'general', 'El nombre es obligatorio.');
        } elseif (mb_strlen($f['name']) > 150) {
            $add('name', 'general', 'El nombre admite hasta 150 caracteres.');
        }
        if (mb_strlen($f['desc']) > 1000) {
            $add('desc', 'general', 'La descripción admite hasta 1000 caracteres.');
        }
        if (! $f['chEnt'] && ! $f['chCor'] && ! $f['chCli']) {
            $add('chEnt', 'origen', 'Elige al menos un origen: Inbox de entrada, Inbox de correo o Clientes.');
        }
        if (! $manual && $f['chCli'] && ! $f['chEnt'] && ! $f['chCor'] && $leadRules) {
            $add('chCli', 'origen', 'Hay reglas de leads (etapa, canal, responsable…) y el único origen es «Clientes»: activa una bandeja o quita esas reglas.');
        }
        $canales = Shape::many($f['rCanal']);
        $deEntrada = array_values(array_diff($canales, ['correo']));
        if (! $manual && in_array('correo', $canales, true) && ! $f['chCor']) {
            $add('rCanal', 'reglas', 'El canal «Correo» solo existe en el Inbox de correo: actívalo en Origen y canales.');
        }
        if (! $manual && $deEntrada && $f['chCor'] && ! $f['chEnt']) {
            $add('rCanal', 'reglas', 'El canal «' . (Lead::SOURCES[$deEntrada[0]] ?? $deEntrada[0]) . '» solo existe en el Inbox de entrada: actívalo en Origen y canales.');
        }
        if (! $manual && $f['match'] === 'any' && $f['rCanal'] === '' && ($f['chEnt'] xor $f['chCor'])) {
            // Dato real: el origen por bandeja se guarda como una regla más; con «Cualquiera» se sumaría a las demás.
            $add('chEnt', 'origen', 'Con «Cualquiera de las reglas» elige las dos bandejas: una sola bandeja se guarda como regla y se sumaría a las demás.');
        }
        if ($manual && ! $members) {
            $add('members', 'miembros', 'Una audiencia personalizada necesita al menos un miembro: usa «Agregar desde Inbox…».');
        }
        if ($sync && $list === '') {
            $add('list', 'destino', 'Elige la lista de correo o «Crear lista nueva al sincronizar».');
        }
        if ($e) {
            return response()->json([
                'message' => 'No se guardó: corrige los campos marcados',
                'errors' => array_map(fn ($x) => [$x['msg']], $e),
                'tabs' => array_map(fn ($x) => $x['tab'], $e),
            ], 422);
        }

        if ($manual) {
            $data = ['type' => Audience::TYPE_MANUAL, 'entity' => 'leads', 'match' => 'all', 'rules' => []];
        } else {
            $spec = $this->builder->normalizeSpec(Shape::encode($f));
            $data = ['type' => Audience::TYPE_RULES, 'entity' => $spec['entity'], 'match' => $spec['match'], 'rules' => $spec['rules']];
        }
        $data += ['name' => $f['name'], 'description' => $f['desc'] !== '' ? $f['desc'] : null];

        return [$data, $f, $members, $sync, $list];
    }

    // ── Vista previa de las reglas ────────────────────────────────────────────

    /** «Vista previa · N miembros coinciden»: total real, desglose por bandeja, con correo y primeros 5. */
    public function preview(Request $request): JsonResponse
    {
        $f = ['chEnt' => $request->boolean('chEnt'), 'chCor' => $request->boolean('chCor'), 'chCli' => $request->boolean('chCli'),
            'match' => $request->input('match') === 'any' ? 'any' : 'all',
            'extra' => is_array($request->input('extra')) ? array_values(array_filter($request->input('extra'), 'is_array')) : []];
        foreach (['rStage', 'rCanal', 'rTag', 'rResp', 'rAct', 'rCli'] as $k) {
            $f[$k] = is_scalar($request->input($k)) ? (string) $request->input($k) : '';
        }
        if (! $f['chEnt'] && ! $f['chCor'] && ! $f['chCli']) {
            return response()->json(['total' => 0, 'ent' => 0, 'cor' => 0, 'cli' => 0, 'email' => 0, 'sample' => []]);
        }

        return response()->json(self::estimate($this->builder, $this->builder->normalizeSpec(Shape::encode($f))));
    }

    public static function estimate(AudienceBuilder $b, array $spec): array
    {
        $lq = $b->leadQuery($spec);
        $cq = $b->customerQuery($spec);
        $ent = $lq ? (clone $lq)->inbox(Lead::INBOX_ENTRADA)->count() : 0;
        $cor = $lq ? (clone $lq)->inbox(Lead::INBOX_CORREO)->count() : 0;
        $cli = $cq ? (clone $cq)->count() : 0;
        $email = ($lq ? (clone $lq)->whereNotNull('leads.contact_email')->where('leads.contact_email', '!=', '')->count() : 0)
            + ($cq ? (clone $cq)->whereNotNull('customers.email')->where('customers.email', '!=', '')->count() : 0);
        $p = $b->preview($spec, 5);

        return [
            'total' => $p['count'], 'ent' => $ent, 'cor' => $cor, 'cli' => $cli, 'email' => $email,
            'sample' => array_map(fn ($m) => ['name' => $m['name'], 'type' => $m['type_label']], $p['members']),
        ];
    }

    // ── Página ────────────────────────────────────────────────────────────────

    private function page(Audience $a, string $mode, ?array $form, ?array $members, ?string $note, Request $request)
    {
        $isNew = ! $a->exists;
        if ($form === null) {
            $form = Shape::decode($a, $a->exists && $a->isManual() ? (Shape::memberInboxes([$a->id])[$a->id] ?? []) : []);
        }
        $a->loadMissing(['creator:id,first_name,last_name', 'emailList:id,name']);
        $mb = $isNew ? null : MembersController::payload($a, $this->builder);
        if ($members === null) {
            // Personalizadas: sus miembros; dinámicas: la muestra de la sección Miembros (no es parte del formulario).
            $members = $mb ? $mb['rows']->all() : [];
        }
        $form['members'] = $form['tipo'] === 'manual'
            ? array_values(array_map(fn ($r) => $r['lead_id'] ?: $r['id'], array_filter($members, fn ($r) => ! empty($r['lead_id']) || (is_int($r['id']) && $r['id'] < 0))))
            : [];
        $form['list'] = $a->email_list_id ? (string) $a->email_list_id : '';
        $form['sync'] = (bool) $a->email_list_id;

        $count = $isNew ? 0 : $this->builder->cachedCount($a);
        $counts = $isNew ? null : $this->headCounts($a, $mb);
        $options = $this->builder->options();
        $catalog = collect($this->builder->catalog())->keyBy('key');
        $ruleItems = $isNew ? [] : $this->ruleItems($a, $catalog);
        $extraLabels = array_values(array_filter(array_map(fn ($r) => $this->describeRule($r, $catalog), $form['extra'])));

        $activeTab = (string) $request->query('tab', $mode === 'ver' ? 'resumen' : 'general');
        $visible = array_keys(array_filter(self::TABS, fn ($t) => $mode === 'ver' ? $t[2] === 'ver' || $t[2] === 'members' : $t[2] !== 'ver'));
        if (! in_array($activeTab, $visible, true)) {
            $activeTab = $mode === 'ver' ? 'resumen' : 'general';
        }

        return view('admin.audiences-v2.ficha.show', [
            'audience' => $a,
            'mode' => $mode,
            'isNew' => $isNew,
            'form' => $form,
            'members' => array_values($members),
            'mb' => $mb ? ['total' => $mb['total'], 'with_email' => $mb['with_email'], 'with_wa' => $mb['with_wa'], 'sample' => $mb['sample'], 'manual' => $mb['manual']] : null,
            'count' => $count,
            'counts' => $counts,
            'options' => $options,
            'ruleItems' => $ruleItems,
            'extraLabels' => $extraLabels,
            'topTags' => $isNew ? [] : $this->topTags($a),
            'history' => $isNew ? [] : $this->history($a, $count),
            'campaigns' => ListController::campaignsUsing($a->email_list_id),
            'syncTargets' => $mode === 'editar' && $count <= 20000 ? $this->syncTargets($a) : null,
            'tabs' => self::TABS,
            'activeTab' => $activeTab,
            'note' => $note,
            'canEdit' => Shape::can('edit'),
            'canCreate' => Shape::can('create'),
            'canDelete' => Shape::can('delete'),
        ]);
    }

    /** «Al sincronizar» (Destino): mismo cálculo que la sincronización clásica (AudienceBuilder::emailListTargets). */
    private function syncTargets(Audience $a): array
    {
        $t = $this->builder->emailListTargets($a->spec());

        return ['with_email' => max(0, count($t['customer_ids']) - $t['without_email']), 'skipped_leads' => $t['skipped_leads']];
    }

    /** Cifras del encabezado: CON CORREO y CON WHATSAPP (WhatsApp solo existe en leads). */
    private function headCounts(Audience $a, ?array $mb): array
    {
        if ($a->isManual()) {
            return ['email' => $mb['with_email'] ?? 0, 'wa' => $mb['with_wa'] ?? 0];
        }
        $spec = $a->spec();
        $lq = $this->builder->leadQuery($spec);
        $cq = $this->builder->customerQuery($spec);
        $email = ($lq ? (clone $lq)->whereNotNull('leads.contact_email')->where('leads.contact_email', '!=', '')->count() : 0)
            + ($cq ? (clone $cq)->whereNotNull('customers.email')->where('customers.email', '!=', '')->count() : 0);
        $wa = $lq ? (clone $lq)->where(fn ($q) => $q->where('leads.source', 'whatsapp')->orWhereNotNull('leads.whatsapp_conversation_id')
            ->orWhere(fn ($x) => $x->whereNotNull('leads.contact_whatsapp')->where('leads.contact_whatsapp', '!=', '')))->count() : 0;

        return ['email' => $email, 'wa' => $wa];
    }

    /** «Cómo se arma» / pestaña Reglas: cada regla real en texto. */
    private function ruleItems(Audience $a, $catalog): array
    {
        if ($a->isManual()) {
            return [];
        }

        return array_values(array_filter(array_map(fn ($r) => ($t = $this->describeRule($r, $catalog)) ? ['t' => $t, 'field' => $r['field'] ?? ''] : null, (array) ($a->rules ?: []))));
    }

    /** Texto legible de una regla (mismo criterio que AudienceController::describeRule). */
    private function describeRule(array $rule, $catalog): ?string
    {
        $field = $catalog->get($rule['field'] ?? '');
        if (! $field) {
            return null;
        }
        $op = collect($field['ops'])->firstWhere('key', $rule['op'] ?? '');
        if (! $op) {
            return null;
        }
        $v = $rule['value'] ?? null;
        $options = collect($field['options'])->pluck('label', 'value');
        $value = match ($op['input']) {
            'multi' => collect((array) $v)->map(fn ($x) => $options[(string) $x] ?? $x)->implode(', '),
            'select' => $options[(string) $v] ?? $v,
            'daterange' => trim(($v['from'] ?? '…') . ' a ' . ($v['to'] ?? '…')),
            'number' => str_contains($rule['field'], 'purchases') ? '$' . number_format((float) $v, 2) : (string) $v . (in_array($rule['op'], ['within', 'older'], true) || $rule['field'] === 'customer.quoted_within' ? ' días' : ''),
            'none' => '',
            default => (string) $v,
        };

        return trim($field['label'] . ' ' . $op['label'] . ($value !== '' ? ': ' . $value : ''));
    }

    /** «Etiquetas más comunes · Entre los miembros»: las 5 más usadas (leads y clientes de la audiencia). */
    private function topTags(Audience $a): array
    {
        $spec = $a->spec();
        $counts = [];
        if ($lq = $this->builder->leadQuery($spec)) {
            $ids = (clone $lq)->toBase()->select('leads.id');
            foreach (DB::table('lead_tag')->join('tags', 'tags.id', '=', 'lead_tag.tag_id')->whereIn('lead_tag.lead_id', $ids)
                ->groupBy('tags.name')->selectRaw('tags.name, count(*) as n')->pluck('n', 'name') as $name => $n) {
                $counts[$name] = ($counts[$name] ?? 0) + (int) $n;
            }
        }
        if ($cq = $this->builder->customerQuery($spec)) {
            $ids = (clone $cq)->toBase()->select('customers.id');
            foreach (DB::table('customer_tag')->join('tags', 'tags.id', '=', 'customer_tag.tag_id')->whereIn('customer_tag.customer_id', $ids)
                ->groupBy('tags.name')->selectRaw('tags.name, count(*) as n')->pluck('n', 'name') as $name => $n) {
                $counts[$name] = ($counts[$name] ?? 0) + (int) $n;
            }
        }
        arsort($counts);

        return array_slice(array_keys($counts), 0, 5);
    }

    /** Registro: eventos reales (alta, última edición, último conteo y, en personalizadas, altas de miembros por día). */
    private function history(Audience $a, int $count): array
    {
        $out = [];
        if ($a->last_computed_at) {
            $out[] = [$a->last_computed_at, 'Sistema', 'Recalculó el conteo: ' . number_format($count) . ' miembros'];
        }
        if ($a->isManual()) {
            $rows = DB::table('audience_members')->leftJoin('users', 'users.id', '=', 'audience_members.added_by')
                ->where('audience_id', $a->id)
                ->groupBy(DB::raw('DATE(audience_members.created_at)'), 'audience_members.added_by', 'audience_members.source', 'users.first_name', 'users.last_name')
                ->selectRaw('DATE(audience_members.created_at) as d, max(audience_members.created_at) as at, audience_members.source as src, users.first_name, users.last_name, count(*) as n')
                ->orderByDesc('at')->limit(8)->get();
            foreach ($rows as $r) {
                $from = ['inbox_entrada' => 'desde el Inbox de entrada', 'inbox_correo' => 'desde el Inbox de correo', 'audiencias' => 'desde Audiencias', 'ficha_lead' => 'desde la ficha del lead', 'ficha_cliente' => 'desde la ficha del cliente'][$r->src] ?? '';
                $out[] = [$r->at, $r->first_name ? Shape::userShort($r) : '—', 'Agregó ' . $r->n . ((int) $r->n === 1 ? ' miembro ' : ' miembros ') . $from];
            }
        }
        if ($a->updated_at && $a->created_at && $a->updated_at->gt($a->created_at->copy()->addSeconds(2))) {
            $out[] = [$a->updated_at, '—', 'Última edición'];
        }
        $out[] = [$a->created_at, Shape::userShort($a->creator), $a->isManual() ? 'Creó la audiencia personalizada' : 'Creó la audiencia'];
        usort($out, fn ($x, $y) => strtotime((string) $y[0]) <=> strtotime((string) $x[0]));

        return array_map(fn ($e) => ['when' => $e[0] ? Shape::date($e[0]) . ' · ' . \Illuminate\Support\Carbon::parse($e[0])->format('H:i') : '—', 'who' => $e[1], 'what' => $e[2]], $out);
    }
}
