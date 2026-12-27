<?php

namespace App\Http\Controllers\Backend\EmailTemplatesV2;

use App\Http\Controllers\Controller;
use App\Models\EmailTemplate;
use App\Support\EmailTemplates\Catalog;
use App\Support\EmailTemplates\Usage;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** Plantillas de correo v2 — índice (Plantillas-correo.dc.html, aprobado el 27 dic 2026). */
class ListController extends Controller
{
    public const GRID_KEY = 'email-templates-v2';

    public const STATES = ['uso' => ['En uso', 'ok'], 'disp' => ['Disponible', 'info'], 'off' => ['Inactiva', 'neu']];

    public function __construct(private Usage $usage)
    {
    }

    public function index(Request $request)
    {
        abort_unless(EmailTemplate::ready(), 503, 'Falta aplicar la migración de Plantillas de correo.');
        $base = url('/admin/plantillas-correo-v2');
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Plantillas de correo',
            'noun' => ['one' => 'plantilla', 'many' => 'plantillas'],
            'keyCol' => 'name',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por nombre, asunto o envío…'],
                ['key' => 'use', 'label' => 'Para qué es', 'all' => 'Todos los usos', 'options' => self::uses()],
                ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => self::states()],
            ],
            'variants' => [
                ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todas las plantillas', 'query' => new \stdClass()],
                ['slug' => 'cotizacion', 'name' => 'De cotización', 'desc' => 'Se ofrecen al enviar una cotización', 'query' => ['use' => 'cotizacion']],
                ['slug' => 'pedido', 'name' => 'De pedidos', 'desc' => 'Correos de la tienda', 'query' => ['use' => 'pedido']],
            ],
            'kpis' => $this->kpis($this->rows([])),
            'bulk' => [
                ['id' => 'activate', 'label' => 'Activar', 'kind' => 'post', 'action' => 'activate', 'permission' => ['email-marketing', 'edit']],
                ['id' => 'deactivate', 'label' => 'Desactivar', 'kind' => 'post', 'action' => 'deactivate', 'permission' => ['email-marketing', 'edit']],
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => ['email-marketing', 'delete']],
            ],
            'emptyText' => 'Ninguna plantilla cumple con el filtro.',
            'urls' => [
                'data' => route('admin.email-templates-v2.data'),
                'layouts' => route('admin.email-templates-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'copy' => route('admin.email-templates-v2.create') . '?copy=__ID__',
                'bulk' => route('admin.email-templates-v2.bulk'),
                'deps' => route('admin.email-templates-v2.dependencies'),
                'destroy' => route('admin.email-templates-v2.destroy'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => self::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => [
            'section' => 'Comunicación',
            'title' => 'Plantillas de correo',
            'index' => 'Índice de plantillas de correo',
            'subtitle' => 'Diseña el correo una vez y úsalo en cotizaciones, pedidos, carritos y campañas. El sistema llena las variables con los datos de cada cliente.',
            'classic' => route('admin.email-marketing.index'),
            'actions' => [
                ['id' => 'create', 'label' => 'Nueva plantilla', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['email-marketing', 'create'], 'href' => route('admin.email-templates-v2.create'), 'tooltip' => 'Nueva plantilla: elige para qué es y diseña el correo'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['email-marketing', 'edit'], 'tooltip' => 'Editar la plantilla'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'permission' => ['email-marketing', 'create'], 'tooltip' => 'Nueva plantilla a partir de la seleccionada'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['email-marketing', 'delete'], 'tooltip' => 'Eliminar (no si algún envío la usa)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por nombre, asunto o envío'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ]]);
    }

    public function data(Request $request): JsonResponse
    {
        $all = $this->rows(['edit' => Grid::can('email-marketing', 'edit'), 'create' => Grid::can('email-marketing', 'create'), 'delete' => Grid::can('email-marketing', 'delete')]);
        $f = self::fieldFilters($request);
        $rows = Grid::search($all, (string) ($f['q'] ?? ''));
        foreach (['use', 'est'] as $k) {
            if (isset($f[$k])) {
                $rows = $rows->where($k, $f[$k]);
            }
        }
        $rows = Grid::filterColumns($rows->values(), self::columns(), $request);
        $rows = Grid::sort($rows, $request, ['name' => 'name', 'use' => 'use_label', 'subject' => 'subject', 'sends' => 'sends', 'sys' => 'sys_label', 'by' => 'by', 'upd' => '_upd', 'est' => 'est_label']);

        return Grid::respond($rows, $request, ['kpis' => $this->kpis($all)]);
    }

    /** Lote: activar o desactivar. Una que ya usa algún envío no se desactiva: primero hay que elegir otra ahí. */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['action.in' => 'Acción en lote no válida.']);
        $on = $data['action'] === 'activate';
        $n = 0;
        $busy = [];
        foreach (EmailTemplate::whereIn('id', $data['ids'])->orderBy('name')->get() as $t) {
            if ($t->is_active === $on) {
                continue;
            }
            if (! $on && ($why = self::busy($t, $this->usage))) {
                $busy[] = '«' . $t->name . '»: ' . $why;

                continue;
            }
            $t->update(['is_active' => $on]);
            $n++;
        }
        if (! $n && $busy) {
            return response()->json(['message' => $busy[0] . '.'], 422);
        }

        return response()->json(['ok' => true, 'done' => $n, 'message' => ($n === 0 ? 'Nada que cambiar: ya estaban así.'
            : $n . ($n === 1 ? ' plantilla ' : ' plantillas ') . ($on ? 'activada' : 'desactivada') . ($n === 1 ? '.' : 's.')) . ($busy ? ' No se desactivó ' . $busy[0] . '.' : '')]);
    }

    /** Por qué no se puede quitar de en medio, o null si nada la usa. */
    public static function busy(EmailTemplate $t, Usage $usage): ?string
    {
        if ($t->is_system) {
            return 'es la plantilla del sistema con la que sale el correo si nadie elige otra';
        }
        $sends = $usage->of($t);

        return $sends ? 'la usa «' . $sends[0]['send'] . '»' . (count($sends) > 1 ? ' y ' . (count($sends) - 1) . ' más' : '') . '; primero elige otra plantilla ahí' : null;
    }

    public static function state(EmailTemplate $t, array $sends): string
    {
        return ! $t->is_active ? 'off' : ($sends ? 'uso' : 'disp');
    }

    private function rows(array $can): Collection
    {
        return EmailTemplate::with('creator')->orderBy('name')->get()->map(function (EmailTemplate $t) use ($can) {
            $sends = $this->usage->of($t);
            $est = self::state($t, $sends);
            $use = Catalog::use($t->purpose);
            $show = route('admin.email-templates-v2.show', $t->id);
            $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
            if (! empty($can['edit'])) {
                $menu[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
            }
            if (! empty($can['create'])) {
                $menu[] = ['id' => 'copy', 'label' => 'Copiar', 'url' => route('admin.email-templates-v2.create', ['copy' => $t->id])];
            }
            $menu[] = ['id' => '-'];
            $menu[] = ['id' => 'preview', 'label' => 'Vista previa', 'url' => route('admin.email-templates-v2.preview', $t->id), 'blank' => true];
            if (! empty($can['edit'])) {
                $menu[] = ['id' => 'test', 'label' => 'Enviar prueba', 'url' => $show . '?tab=prueba'];
                $menu[] = ['id' => '-'];
                $menu[] = ['id' => 'toggle', 'label' => $t->is_active ? 'Desactivar' : 'Activar', 'action' => 'post', 'post' => route('admin.email-templates-v2.bulk'), 'body' => ['action' => $t->is_active ? 'deactivate' : 'activate', 'ids' => [$t->id]]];
            }
            if (! empty($can['delete'])) {
                $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
            }

            return [
                'id' => $t->id, 'name' => $t->name, 'use' => $use, 'use_label' => Catalog::USES[$use][0], 'use_tone' => Catalog::USES[$use][1],
                'subject' => $t->subject, 'sends' => implode(', ', array_column($sends, 'send')) ?: '—',
                'sys' => $t->is_system ? 'si' : 'no', 'sys_label' => $t->is_system ? 'Sí' : 'No', 'sys_tone' => 'neu',
                'by' => $t->creator ? Grid::userName($t->creator) : 'Sistema', 'upd' => SapDate::d($t->updated_at, '—'), '_upd' => (string) $t->updated_at,
                'est' => $est, 'est_label' => self::STATES[$est][0], 'est_tone' => self::STATES[$est][1],
                'url' => $show, 'row_class' => $t->is_active ? '' : 'lgx-row-off', 'menu' => $menu,
                '_search' => $t->name . ' ' . $t->subject . ' ' . implode(' ', array_column($sends, 'send')),
            ];
        });
    }

    private function kpis(Collection $rows): array
    {
        $kpi = fn ($k, $label, $desc, $color) => ['key' => $k, 'label' => $label, 'value' => (string) $rows->where('est', $k)->count(), 'desc' => $desc, 'color' => $color, 'filter' => ['est' => $k]];

        return [$kpi('uso', 'En uso', 'con al menos un envío', '#15803d'), $kpi('disp', 'Disponibles', 'listas para elegirse', '#1d4ed8'), $kpi('off', 'Inactivas', 'no se ofrecen', '#4b5563')];
    }

    private static function uses(): array
    {
        return array_map(fn ($k, $u) => ['value' => $k, 'label' => $u[0], 'tone' => $u[1]], array_keys(Catalog::USES), Catalog::USES);
    }

    private static function states(): array
    {
        return array_map(fn ($k, $s) => ['value' => $k, 'label' => $s[0], 'tone' => $s[1]], array_keys(self::STATES), self::STATES);
    }

    private static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'use', 'est']), fn ($v) => is_string($v) && $v !== '');
    }

    public static function columns(): array
    {
        return Grid::columns([
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 270, 'bold' => true, 'titleKey' => 'name'],
            ['key' => 'use', 'label' => 'Para qué es', 'type' => 'enum', 'width' => 170, 'render' => 'pill', 'options' => self::uses()],
            ['key' => 'subject', 'label' => 'Asunto', 'type' => 'text', 'width' => 360, 'titleKey' => 'subject'],
            ['key' => 'sends', 'label' => 'Sale en', 'type' => 'text', 'width' => 250, 'titleKey' => 'sends'],
            ['key' => 'sys', 'label' => 'Del sistema', 'type' => 'enum', 'width' => 100, 'render' => 'pill', 'visible' => false, 'options' => [['value' => 'si', 'label' => 'Sí'], ['value' => 'no', 'label' => 'No']]],
            ['key' => 'by', 'label' => 'Creada por', 'type' => 'text', 'width' => 140, 'visible' => false],
            ['key' => 'upd', 'label' => 'Actualizada', 'type' => 'text', 'width' => 110],
            ['key' => 'est', 'label' => 'Estatus', 'type' => 'enum', 'width' => 110, 'render' => 'pill', 'options' => self::states()],
        ]);
    }
}
