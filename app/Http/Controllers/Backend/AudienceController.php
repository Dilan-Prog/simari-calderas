<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Audience;
use App\Models\EmailList;
use App\Services\AudienceBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Audiencias: segmentos dinámicos de leads y/o clientes por reglas (etiquetas, origen, etapa, fechas...).
 * Se exportan a CSV (lista completa o Customer Match para Google Ads / Meta) y se sincronizan con una
 * lista de Email marketing. Permiso 'audiences'.
 */
class AudienceController extends Controller
{
    public function __construct(private AudienceBuilder $builder)
    {
    }

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $audiences = Audience::query()
            ->with(['creator:id,first_name,last_name', 'emailList:id,name'])
            ->when($q !== '', fn ($w) => $w->where('name', 'like', '%' . $q . '%'))
            ->latest('updated_at')
            ->get();

        $counts = [];
        foreach ($audiences as $a) {
            $counts[$a->id] = $this->builder->cachedCount($a);
        }

        return view('admin.audiences.index', compact('audiences', 'counts', 'q'));
    }

    public function create(): View
    {
        return $this->form(new Audience(['entity' => 'leads', 'match' => 'all', 'rules' => []]));
    }

    public function edit(Audience $audience): View|RedirectResponse
    {
        // Las personalizadas (manuales) no tienen reglas: con la vista v2 encendida se editan ahí.
        if ($audience->isManual() && \App\Support\SapAudiencesUi::enabled()) {
            return redirect()->route('admin.audiences-v2.edit', $audience);
        }

        return $this->form($audience);
    }

    private function form(Audience $audience): View
    {
        return view('admin.audiences.form', [
            'audience' => $audience,
            'catalog'  => $this->builder->catalog(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $audience = Audience::create($data + ['created_by' => $request->user()?->id]);

        return redirect()->route('admin.audiences.show', $audience)->with('success', 'Audiencia creada.');
    }

    public function update(Request $request, Audience $audience): RedirectResponse
    {
        $audience->update($this->validated($request));

        return redirect()->route('admin.audiences.show', $audience)->with('success', 'Audiencia actualizada.');
    }

    public function destroy(Audience $audience): RedirectResponse
    {
        $audience->delete();

        return redirect()->route('admin.audiences.index')->with('success', 'Audiencia eliminada. La lista de correo ligada (si había) se conserva.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'        => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
            'entity'      => 'required|in:' . implode(',', array_keys(Audience::ENTITIES)),
            'match'       => 'required|in:all,any',
            'rules'       => 'nullable',
        ], [], ['name' => 'nombre', 'entity' => 'tipo', 'match' => 'coincidencia']);

        $spec = $this->builder->normalizeSpec([
            'entity' => $data['entity'],
            'match'  => $data['match'],
            'rules'  => $this->decodeRules($data['rules'] ?? null),
        ]);

        return [
            'name'        => $data['name'],
            'description' => $data['description'] ?? null,
            'entity'      => $spec['entity'],
            'match'       => $spec['match'],
            'rules'       => $spec['rules'],
        ];
    }

    private function decodeRules(mixed $rules): array
    {
        if (is_string($rules)) {
            $rules = json_decode($rules, true);
        }

        return is_array($rules) ? $rules : [];
    }

    /** Vista previa en vivo del constructor: conteo + primeros 20 miembros. */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'entity' => 'required|in:' . implode(',', array_keys(Audience::ENTITIES)),
            'match'  => 'nullable|in:all,any',
            'rules'  => 'nullable',
        ]);

        return response()->json($this->builder->preview([
            'entity' => $data['entity'],
            'match'  => $data['match'] ?? 'all',
            'rules'  => $this->decodeRules($data['rules'] ?? null),
        ], 20));
    }

    public function show(Request $request, Audience $audience): View
    {
        $search = trim((string) $request->query('q', ''));
        $members = $this->builder->paginate($audience->spec(), $search, 25)->withQueryString();
        $count = $this->builder->cachedCount($audience);

        $catalog = collect($this->builder->catalog())->keyBy('key');
        $ruleLabels = collect($audience->rules ?: [])->map(fn ($r) => $this->describeRule($r, $catalog))->filter()->values();

        return view('admin.audiences.show', compact('audience', 'members', 'count', 'search', 'ruleLabels'));
    }

    /** Texto legible de una regla ("Etiquetas tiene alguna de: VIP, Distribuidor"). */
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
            'multi'     => collect((array) $v)->map(fn ($x) => $options[(string) $x] ?? $x)->implode(', '),
            'select'    => $options[(string) $v] ?? $v,
            'daterange' => trim(($v['from'] ?? '…') . ' a ' . ($v['to'] ?? '…')),
            'number'    => str_contains($rule['field'], 'purchases') ? '$' . number_format((float) $v, 2) : (string) $v . (in_array($rule['op'], ['within', 'older'], true) || $rule['field'] === 'customer.quoted_within' ? ' días' : ''),
            'none'      => '',
            default     => (string) $v,
        };

        return trim($field['label'] . ' ' . $op['label'] . ($value !== '' ? ': ' . $value : ''));
    }

    // ── Exportar ────────────────────────────────────────────────────────

    /** CSV "Lista completa": tipo, nombre, empresa, correo, teléfono, etiquetas. */
    public function exportFull(Audience $audience): StreamedResponse
    {
        $rows = $this->builder->rows($audience->spec());
        $file = 'audiencia-' . Str::slug($audience->name) . '-' . now()->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM: Excel abre bien los acentos
            fputcsv($out, ['Tipo', 'Nombre', 'Empresa', 'Correo', 'Teléfono', 'Etiquetas']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['type_label'],
                    self::cell($r['name']),
                    self::cell($r['company']),
                    $r['email'] ?? '',
                    $r['phone'] ?? '',
                    self::cell(collect($r['tags'])->pluck('name')->implode(', ')),
                ]);
            }
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * CSV Customer Match (Google Ads / Meta): Email, Phone, First Name, Last Name, Country, Zip.
     * Correo en minúsculas y sin espacios, teléfono en E.164. Con ?hash=1 los datos personales van
     * normalizados y luego en SHA-256 (País y C.P. sin hash, como los pide Google).
     */
    public function exportCustomerMatch(Request $request, Audience $audience): StreamedResponse
    {
        $hash = $request->boolean('hash');
        $rows = $this->builder->rows($audience->spec());
        $file = 'customer-match-' . Str::slug($audience->name) . ($hash ? '-sha256' : '') . '-' . now()->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($rows, $hash) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Email', 'Phone', 'First Name', 'Last Name', 'Country', 'Zip']);
            foreach ($rows as $r) {
                if (empty($r['email']) && empty($r['phone'])) {
                    continue; // sin correo ni teléfono no hay con qué hacer match
                }
                fputcsv($out, AudienceBuilder::customerMatchRow($r, $hash));
            }
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Evita que una celda de texto se interprete como fórmula al abrir el CSV en Excel. */
    private static function cell(?string $v): string
    {
        $v = (string) $v;

        return $v !== '' && in_array($v[0], ['=', '@', '-', '+'], true) ? "'" . $v : $v;
    }

    // ── Email marketing ─────────────────────────────────────────────────

    /** Crea/actualiza la lista estática "Audiencia: {nombre}" con los clientes de la audiencia. */
    public function syncEmailList(Audience $audience): RedirectResponse
    {
        $targets = $this->builder->emailListTargets($audience->spec());

        $list = DB::transaction(function () use ($audience, $targets) {
            $list = $audience->emailList ?? EmailList::where('name', $audience->emailListName())->first();
            if ($list) {
                $list->update(['name' => $audience->emailListName(), 'type' => 'static', 'filter_definition' => null]);
            } else {
                $list = EmailList::create(['name' => $audience->emailListName(), 'type' => 'static', 'filter_definition' => null]);
            }

            $current = $list->members()->pluck('customers.id')->map(fn ($id) => (int) $id)->all();
            $wanted = $targets['customer_ids'];
            $remove = array_values(array_diff($current, $wanted));
            $add = array_values(array_diff($wanted, $current));
            if ($remove) {
                $list->members()->detach($remove);
            }
            if ($add) {
                $now = now();
                $list->members()->attach(collect($add)->mapWithKeys(fn ($id) => [$id => ['added_at' => $now]])->all());
            }

            DB::table('audiences')->where('id', $audience->id)->update(['email_list_id' => $list->id]);

            return $list;
        });

        $msg = 'Lista de correo «' . $list->name . '» sincronizada: ' . count($targets['customer_ids']) . ' cliente(s).';
        if ($targets['skipped_leads']) {
            $msg .= ' Se omitieron ' . $targets['skipped_leads'] . ' lead(s) sin registro de cliente (agrégalos como cliente para incluirlos).';
        }
        if ($targets['without_email']) {
            $msg .= ' ' . $targets['without_email'] . ' cliente(s) no tienen correo y no recibirán campañas.';
        }

        return redirect()->route('admin.audiences.show', $audience)
            ->with('success', $msg)
            ->with('sync_result', $targets + ['list_id' => $list->id]);
    }
}
