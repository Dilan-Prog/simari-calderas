<?php

namespace App\Http\Controllers\Backend\SeoV2;

use App\Http\Controllers\Backend\RedirectsV2\FichaController as RedirectFicha;
use App\Http\Controllers\Controller;
use App\Models\Redirect;
use App\Support\LogisticsV2\Grid;
use App\Support\Seo\GlobalSeo;
use App\Support\Seo\RobotsTxt;
use App\Support\Seo\VerificationCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * SEO Global — Ficha (Ver / Editar). Todos los ajustes comparten la misma ficha con pestañas; cada fila de la lista
 * abre la suya. Un campo vacío deja al sitio como estaba. Las redirecciones se crean con el controlador de Redirecciones.
 */
class FichaController extends Controller
{
    private const TABS = ['metadatos' => 'Metadatos', 'indexacion' => 'Indexación', 'redirecciones' => 'Redirecciones',
        'schema' => 'Datos estructurados', 'verificacion' => 'Verificación', 'historial' => 'Historial'];

    private const REDIRECT_ROWS = 100;

    public function show(Request $request, int $item)
    {
        return $this->page($request, $item, 'ver');
    }

    public function edit(Request $request, int $item)
    {
        return $this->page($request, $item, 'editar');
    }

    public function update(Request $request, int $item): JsonResponse
    {
        abort_unless(isset(SeoItems::ITEMS[$item]), 404);
        $values = $this->validated($request);
        $changed = [];

        DB::transaction(function () use ($request, $values, &$changed) {
            // Primero la redirección: si no pasa su propia validación (duplicada, ciclo…), no se guarda nada.
            if ($request->filled('old_path') || $request->filled('new_path')) {
                $this->createRedirect($request);
                $changed[] = 'redirección';
            }
            foreach ($values as $key => $new) {
                $old = GlobalSeo::get($key);
                if ($old !== $new) {
                    GlobalSeo::put($key, $new, auth()->id());
                    SeoItems::log(SeoItems::FIELDS[$key][0], 'updated', SeoItems::describe($key, $old, $new), [$key => $old], [$key => $new]);
                    $changed[] = $key;
                }
            }
        });
        GlobalSeo::flush();

        return response()->json([
            'ok' => true, 'changed' => count($changed),
            'message' => $changed ? 'SEO Global guardado: ' . count($changed) . (count($changed) === 1 ? ' cambio' : ' cambios') . ' ya en el sitio.' : 'No había cambios por guardar.',
            'redirect' => route('admin.seo-v2.show', $item),
        ]);
    }

    /** @return array<string, string> solo los campos que llegaron, ya normalizados ('' = volver al valor del sitio) */
    private function validated(Request $request): array
    {
        $in = $request->validate([
            'title_template' => ['nullable', 'string', 'max:120'],
            'title_separator' => ['nullable', Rule::in(GlobalSeo::SEPARATORS)],
            'canonical_domain' => ['nullable', 'string', 'max:200'],
            'default_description' => ['nullable', 'string', 'max:1000'],
            'og_image' => ['nullable', 'string', 'max:500', 'regex:~^(https?://|/(?!/))[^\s"\'<>\\\\]+$~i'],
            'robots_txt' => ['nullable', 'string', 'max:' . RobotsTxt::MAX],
            'noindex_filters' => ['nullable', 'boolean'],
            'org_legal_name' => ['nullable', 'string', 'max:200'],
            'org_phone' => ['nullable', 'string', 'max:40', 'regex:/^\+?[0-9()\-\s.]{7,}$/'],
            'org_address' => ['nullable', 'string', 'max:300'],
            'org_publish_contact' => ['nullable', 'boolean'],
            'google_verification' => ['nullable', 'string', 'max:400'],
            'bing_verification' => ['nullable', 'string', 'max:400'],
        ], [
            'title_separator.in' => 'Elige un separador de la lista.',
            'og_image.regex' => 'La imagen debe ser una dirección https://… o una ruta que empiece con /, sin espacios.',
            'org_phone.regex' => 'Escribe un teléfono válido, por ejemplo 477 123 4567.',
            'robots_txt.max' => 'robots.txt es demasiado largo.',
            'string' => 'Escribe un texto.', 'boolean' => 'Elige sí o no.', 'max' => 'Máximo :max caracteres.',
        ]);
        $v = array_map(fn ($x) => trim((string) $x), $in);
        $err = [];

        if (($t = $v['title_template'] ?? '') !== '') {
            if (substr_count($t, '{titulo}') !== 1) {
                $err['title_template'] = 'La plantilla de título debe incluir {titulo}' . (str_contains($t, '{titulo}') ? ' una sola vez.' : '.');
            } elseif (preg_match('/[{}<>]/', str_replace(['{titulo}', '{sep}'], '', $t))) {
                $err['title_template'] = 'En la plantilla solo se pueden usar {titulo} y {sep}.';
            }
        }
        if (($v['title_separator'] ?? '') === GlobalSeo::DEFAULT_SEPARATOR) {
            $v['title_separator'] = '';
        }
        if (isset($v['default_description'])) {
            $v['default_description'] = trim(preg_replace('/\s+/u', ' ', $v['default_description']));
            if (($n = mb_strlen($v['default_description'])) > 160) {
                $err['default_description'] = 'La meta descripción por defecto tiene ' . $n . ' caracteres; Google muestra hasta 160.';
            }
        }
        if (($v['canonical_domain'] ?? '') !== '') {
            [$v['canonical_domain'], $e] = $this->domain($v['canonical_domain'], $request->boolean('canonical_confirm'));
            if ($e) {
                $err['canonical_domain'] = $e;
            }
        }
        if (isset($v['robots_txt'])) {
            $v['robots_txt'] = RobotsTxt::normalize($v['robots_txt']);
            if ($v['robots_txt'] === RobotsTxt::normalize(RobotsTxt::default())) {
                $v['robots_txt'] = '';
            }
            if ($v['robots_txt'] !== '' && ($p = RobotsTxt::problem($v['robots_txt']))) {
                $err['robots_txt'] = $p;
            }
        }
        if (array_key_exists('noindex_filters', $v)) {
            $v['noindex_filters'] = $request->boolean('noindex_filters') ? '' : '0';
        }
        if (array_key_exists('org_publish_contact', $v)) {
            $v['org_publish_contact'] = $request->boolean('org_publish_contact') ? '1' : '';
            if ($v['org_publish_contact'] === '1' && ($v['org_phone'] ?? GlobalSeo::get('org_phone')) === '' && ($v['org_address'] ?? GlobalSeo::get('org_address')) === '') {
                $err['org_publish_contact'] = 'Escribe el teléfono o la dirección que se va a publicar.';
            }
        }
        if (($v['org_legal_name'] ?? '') === GlobalSeo::DEFAULT_LEGAL_NAME) {
            $v['org_legal_name'] = '';
        }
        foreach (['google', 'bing'] as $engine) {
            if (isset($v[$engine . '_verification'])) {
                [$v[$engine . '_verification'], $e] = VerificationCode::parse($engine, $v[$engine . '_verification']);
                if ($e) {
                    $err[$engine . '_verification'] = $e;
                }
            }
        }
        if (($v['google_verification'] ?? '') === GlobalSeo::BUILT_IN_GOOGLE) {
            $v['google_verification'] = '';
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return $v;
    }

    /** @return array{0: string, 1: ?string} [https://dominio, error] */
    private function domain(string $value, bool $confirmed): array
    {
        $value = strtolower(rtrim($value, '/'));
        if (! preg_match('~^https://((?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9])$~', $value, $m)) {
            return [$value, 'Escribe solo el dominio con https y sin ruta, por ejemplo https://' . GlobalSeo::SITE_HOST];
        }
        if ($m[1] === 'www.' . GlobalSeo::SITE_HOST) {
            return [$value, 'El sitio redirige «www» al dominio sin www; usa https://' . GlobalSeo::SITE_HOST];
        }
        if (! $confirmed && ! in_array(preg_replace('/^www\./', '', $m[1]), GlobalSeo::ownHosts(), true) && $value !== GlobalSeo::get('canonical_domain')) {
            return [$value, $m[1] . ' no es el dominio de este sitio: Google dejaría de mostrar estas páginas y mostraría las de ese dominio. Si es correcto, activa «Confirmo que es otro dominio» y guarda otra vez.'];
        }

        return [$value, null];
    }

    /** Misma validación y lógica que el módulo Redirecciones (sin ciclos ni cadenas). */
    private function createRedirect(Request $request): void
    {
        if (! Grid::can('products', 'create')) {
            throw ValidationException::withMessages(['old_path' => 'Tu rol no puede crear redirecciones.']);
        }
        $sub = Request::create('/', 'POST', ['old_path' => $request->input('old_path'), 'new_path' => $request->input('new_path'), 'status_code' => '301']);
        $res = app(RedirectFicha::class)->store($sub)->getData(true);
        SeoItems::log(4, 'updated', $res['message']);
    }

    private function page(Request $request, int $item, string $mode)
    {
        abort_unless(isset(SeoItems::ITEMS[$item]), 404);
        [$name, $grp, $scope, , $tab] = SeoItems::ITEMS[$item];
        if (! isset(self::TABS[$request->query('tab')])) {
            return redirect()->route($mode === 'ver' ? 'admin.seo-v2.show' : 'admin.seo-v2.edit', ['item' => $item, 'tab' => $tab]);
        }
        $ro = $mode === 'ver';
        $row = SeoItems::rows()->firstWhere('id', $item);
        $base = route('admin.seo-v2.show', $item);
        $index = route('admin.seo-v2.index');
        $canRedirects = Grid::can('products', 'view');
        $total = Redirect::count();

        $actions = $ro ? [
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['settings', 'edit'], 'tooltip' => 'Editar los ajustes SEO'],
            ['id' => 'export', 'label' => 'Exportar configuración', 'icon' => 'export', 'group' => 2, 'href' => route('admin.seo-v2.export'), 'tooltip' => 'Descargar los valores que usa el sitio (.csv)'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
        ] : [
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S): se aplica en el sitio al momento'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
        ];
        $tabs = collect(self::TABS)->map(fn ($l, $k) => ['key' => $k, 'label' => $l] + ($k === 'redirecciones' ? ['count' => $total] : []))->values()->all();

        return view('admin.logistics-v2.ficha', ['f' => [
            'mode' => $mode, 'section' => 'Ecommerce', 'title' => $name, 'crumb' => 'SEO Global', 'indexUrl' => $index, 'classic' => null,
            'actions' => $actions, 'pageKey' => 'seo-v2-ficha', 'tabs' => $tabs,
            'head' => [
                'tint' => '#e8effd', 'tileColor' => '#1d4ed8',
                'svg' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z',
                'eyebrow' => 'SEO GLOBAL', 'name' => $name, 'status' => [$row['est_label'], $row['est_tone']],
                'idLabel' => 'Grupo', 'id' => SeoItems::GROUPS[$grp][0],
                'keys' => [['Alcance', $scope], ['Última revisión', $row['reviewed']], ['Detalle', $row['detail']]],
                'chips' => [['ELEMENTOS', number_format($row['items'])], ['ESTADO', $row['est'] === 'ok' ? 'Listo' : 'Por configurar']],
            ],
            'panels' => 'admin.seo-v2.panels',
            'data' => [
                'ro' => $ro, 's' => GlobalSeo::all(), 'robots' => RobotsTxt::normalize(RobotsTxt::current()), 'sitemap' => SeoItems::sitemap(),
                'redirects' => $canRedirects ? Redirect::orderByDesc('updated_at')->orderByDesc('id')->limit(self::REDIRECT_ROWS)->get() : null,
                'redirectTotal' => $total, 'canCreateRedirect' => Grid::can('products', 'create'),
                'history' => SeoItems::history(), 'host' => parse_url(GlobalSeo::get('canonical_domain') ?: url('/'), PHP_URL_HOST),
            ],
            'config' => [
                'mode' => $mode, 'id' => $item, 'label' => $name, 'noun' => ['one' => 'ajuste SEO', 'many' => 'ajustes SEO'],
                'saveUrl' => route('admin.seo-v2.update', $item), 'method' => 'PUT', 'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base . '/editar',
                'tabLabels' => self::TABS,
            ],
        ]]);
    }
}
