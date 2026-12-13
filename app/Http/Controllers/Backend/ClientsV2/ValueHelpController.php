<?php

namespace App\Http\Controllers\Backend\ClientsV2;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use App\Support\ClientCatalogs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Ayuda de valores F4 («lupa») de Clientes v2 (diseño §6.3).
 *
 * GET  admin.clients-v2.f4 {entity} → {columns, rows, createFields?, meta}   (misma forma que ProductsV2)
 * POST admin.clients-v2.f4.store {entity} → alta rápida (solo «tags»), devuelve {row}
 *
 * tipo, doc, src y status son catálogos fijos (App\Support\ClientCatalogs); tags es la tabla
 * compartida `tags` con el número de clientes de cada una (customer_tag).
 */
class ValueHelpController extends Controller
{
    private const ENTITIES = ['tipo', 'doc', 'src', 'status', 'tags'];

    /** Diálogo «Seleccionar {etiqueta}»: título, sustantivo [singular, plural], placeholder, ancho. */
    private const META = [
        'tipo' => ['Seleccionar tipo de persona', ['opción', 'opciones'], 'Buscar…', '560px'],
        'doc' => ['Seleccionar tipo de documento', ['opción', 'opciones'], 'Buscar…', '560px'],
        'src' => ['Seleccionar ¿Cómo nos conoció?', ['opción', 'opciones'], 'Buscar…', '560px'],
        'status' => ['Seleccionar estado del cliente', ['opción', 'opciones'], 'Buscar…', '560px'],
        'tags' => ['Seleccionar etiquetas', ['etiqueta', 'etiquetas'], 'Buscar o escribir una etiqueta nueva…', null],
    ];

    public function index(string $entity): JsonResponse
    {
        abort_unless(in_array($entity, self::ENTITIES, true), 404);

        $data = match ($entity) {
            'tipo' => $this->fixed(ClientCatalogs::TIPO_PERSONA, 'Tipo de persona'),
            'doc' => $this->fixed(ClientCatalogs::DOCUMENT, 'Tipo de documento'),
            'src' => $this->fixed(ClientCatalogs::SOURCE, '¿Cómo nos conoció?'),
            'status' => $this->statuses(),
            'tags' => $this->tags(),
        };
        [$title, $noun, $ph, $width] = self::META[$entity];
        $data['meta'] = array_filter(['title' => $title, 'noun' => $noun, 'placeholder' => $ph, 'width' => $width]);

        return response()->json($data);
    }

    public function store(Request $request, string $entity): JsonResponse
    {
        abort_unless(in_array($entity, self::ENTITIES, true), 404);
        abort_unless($entity === 'tags', 405, 'Esta lista no permite altas desde la ayuda.');

        $data = $request->validate(['name' => ['required', 'string', 'max:60']], [
            'name.required' => 'Escribe la etiqueta.',
            'name.max' => 'La etiqueta admite hasta 60 caracteres.',
        ]);
        $name = trim(preg_replace('/\s+/u', ' ', $data['name']));
        $tag = Tag::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first() ?? Tag::create(['name' => $name]);
        $count = (int) DB::table('customer_tag')->where('tag_id', $tag->id)->count();

        return response()->json(['row' => ['id' => $tag->id, 'label' => $tag->name, 'name' => $tag->name, 'customers' => $count]], $tag->wasRecentlyCreated ? 201 : 200);
    }

    private function fixed(array $map, string $label): array
    {
        $rows = [];
        foreach ($map as $code => $name) {
            $rows[] = ['id' => $code, 'label' => $name, 'name' => $name, 'code' => $code];
        }

        return [
            'columns' => [['key' => 'name', 'label' => $label], ['key' => 'code', 'label' => 'Código', 'mono' => true, 'width' => '110px']],
            'rows' => $rows,
        ];
    }

    private function statuses(): array
    {
        $rows = [];
        foreach (ClientCatalogs::STATUS as $code => [$name, $tone]) {
            $rows[] = ['id' => $code, 'label' => $name, 'name' => $name, 'code' => $code, 'tone' => $tone, 'dot' => ClientCatalogs::TONES[$tone][2]];
        }

        return [
            'columns' => [['key' => 'name', 'label' => 'Estado del cliente', 'dot' => true], ['key' => 'code', 'label' => 'Código', 'mono' => true, 'width' => '110px']],
            'rows' => $rows,
        ];
    }

    private function tags(): array
    {
        $counts = DB::table('customer_tag')->selectRaw('tag_id, COUNT(*) c')->groupBy('tag_id')->pluck('c', 'tag_id');
        $rows = Tag::query()->orderBy('name')->get(['id', 'name'])->map(fn ($t) => [
            'id' => $t->id,
            'label' => $t->name,
            'name' => $t->name,
            'customers' => (int) ($counts[$t->id] ?? 0),
        ])->values();

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Etiqueta'],
                ['key' => 'customers', 'label' => 'Clientes', 'type' => 'number', 'width' => '96px'],
            ],
            'rows' => $rows,
            'createFields' => [['key' => 'name', 'label' => 'Etiqueta nueva', 'required' => true, 'maxlength' => 60]],
        ];
    }
}
