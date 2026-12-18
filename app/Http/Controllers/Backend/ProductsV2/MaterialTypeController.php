<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * «Administrar tipos de material» (FERT, ERSA, ROH, QUIM, HIBE, DIEN, RENT y los propios).
 * Los estándar (is_standard) solo permiten editar la descripción y no se desactivan ni se
 * borran. Desactivar un tipo lo quita de Crear; los productos que ya lo tienen lo conservan.
 * No hay borrado: se desactiva.
 */
class MaterialTypeController extends Controller
{
    public function index(): JsonResponse
    {
        $counts = DB::table('products')->whereNull('deleted_at')->whereNotNull('material_type_id')
            ->groupBy('material_type_id')->selectRaw('material_type_id, COUNT(*) as n')
            ->pluck('n', 'material_type_id');

        return response()->json([
            'types' => DB::table('material_types')->orderByDesc('is_standard')->orderBy('code')->get()
                ->map(fn ($t) => [
                    'id'          => $t->id,
                    'code'        => $t->code,
                    'name'        => $t->name,
                    'description' => $t->description,
                    'is_standard' => (bool) $t->is_standard,
                    'is_active'   => (bool) $t->is_active,
                    'products'    => (int) ($counts[$t->id] ?? 0),
                ])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code'        => ['required', 'string', 'regex:/^[A-Za-z0-9]{2,6}$/', Rule::unique('material_types', 'code')],
            'name'        => ['required', 'string', 'max:60', Rule::unique('material_types', 'name')],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active'   => ['sometimes', 'boolean'],
        ], $this->messages());

        $id = DB::table('material_types')->insertGetId([
            'code'        => strtoupper($data['code']),
            'name'        => trim($data['name']),
            'description' => $data['description'] ?? null,
            'is_standard' => false,
            'is_active'   => (bool) ($data['is_active'] ?? true),
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        return response()->json(['ok' => true, 'id' => $id]);
    }

    public function update(Request $request, int $materialType): JsonResponse
    {
        $type = DB::table('material_types')->find($materialType);
        abort_if(!$type, 404);

        if ($type->is_standard) {
            $data = $request->validate(['description' => ['nullable', 'string', 'max:255']]);
            DB::table('material_types')->where('id', $type->id)->update([
                'description' => $data['description'] ?? null,
                'updated_at'  => now(),
            ]);

            return response()->json(['ok' => true]);
        }

        // El código no cambia al editar (queda en productos e importaciones).
        $data = $request->validate([
            'name'        => ['required', 'string', 'max:60', Rule::unique('material_types', 'name')->ignore($type->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active'   => ['sometimes', 'boolean'],
        ], $this->messages());

        $patch = ['name' => trim($data['name']), 'description' => $data['description'] ?? null, 'updated_at' => now()];
        if (array_key_exists('is_active', $data)) {
            $patch['is_active'] = (bool) $data['is_active'];
        }
        DB::table('material_types')->where('id', $type->id)->update($patch);

        return response()->json(['ok' => true]);
    }

    public function toggleActive(int $materialType): JsonResponse
    {
        $type = DB::table('material_types')->find($materialType);
        abort_if(!$type, 404);

        if ($type->is_standard) {
            return response()->json(['message' => 'Los tipos estándar no se desactivan; solo se edita su descripción.'], 422);
        }

        DB::table('material_types')->where('id', $type->id)->update(['is_active' => !$type->is_active, 'updated_at' => now()]);

        return response()->json(['ok' => true, 'is_active' => !$type->is_active]);
    }

    private function messages(): array
    {
        return [
            'code.required' => 'Código y Nombre son obligatorios.',
            'name.required' => 'Código y Nombre son obligatorios.',
            'code.regex'    => 'El código lleva de 2 a 6 letras o números.',
            'code.unique'   => 'Ya existe un tipo con ese código o nombre.',
            'name.unique'   => 'Ya existe un tipo con ese código o nombre.',
        ];
    }
}
