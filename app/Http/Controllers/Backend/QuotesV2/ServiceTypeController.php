<?php

namespace App\Http\Controllers\Backend\QuotesV2;

use App\Http\Controllers\Controller;
use App\Models\ServiceType;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Tipo de servicio desde la ayuda F4 de Cotizaciones v2: Crear / Editar / Activar-Desactivar / Eliminar.
 * Mismas reglas que Configuración ERP (ErpSettingController): nombre único (100); si hay servicios técnicos
 * que lo usan, «Eliminar» lo desactiva. Nuevo: Clave (service_types.code) ^[A-Z0-9-]+$, única, 20.
 * Lo pueden administrar quienes editan Configuración ERP o Servicios técnicos (el administrador siempre).
 */
class ServiceTypeController extends Controller
{
    public static function canManage(?User $user): bool
    {
        return $user !== null && ($user->hasPermission('erp-settings', 'edit') || $user->hasPermission('technical-services', 'edit'));
    }

    private function rules(?ServiceType $t = null): array
    {
        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique('service_types', 'code')->ignore($t?->id)],
            'name' => ['required', 'string', 'max:100', Rule::unique('service_types', 'name')->ignore($t?->id)],
        ];
    }

    private function row(ServiceType $t): array
    {
        $count = $t->services()->count();

        return [
            'id' => $t->id, 'label' => $t->name, 'code' => $t->code, 'name' => $t->name, 'services' => $count,
            'status' => $t->is_active ? 'Activo' : 'Inactivo', 'inactive' => ! $t->is_active,
        ];
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate($this->rules(), $this->messages());
        $t = ServiceType::create(['code' => $data['code'], 'name' => trim($data['name']), 'is_active' => true]);

        return response()->json(['row' => $this->row($t), 'message' => "Tipo de servicio «{$t->name}» creado."], 201);
    }

    public function update(Request $request, ServiceType $serviceType): JsonResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate($this->rules($serviceType), $this->messages());
        $serviceType->update(['code' => $data['code'], 'name' => trim($data['name'])]);

        return response()->json(['row' => $this->row($serviceType->fresh()), 'message' => 'Tipo de servicio actualizado.']);
    }

    public function toggle(Request $request, ServiceType $serviceType): JsonResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        $serviceType->update(['is_active' => ! $serviceType->is_active]);

        return response()->json(['row' => $this->row($serviceType->fresh()), 'message' => $serviceType->is_active ? 'Tipo de servicio activado.' : 'Tipo de servicio desactivado.']);
    }

    /** Si lo usan servicios técnicos o cotizaciones, se desactiva en lugar de borrarse. */
    public function destroy(Request $request, ServiceType $serviceType): JsonResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        $usedByServices = $serviceType->services()->exists();
        $usedByQuotes = \Illuminate\Support\Facades\Schema::hasColumn('quotes', 'service_type_id')
            && \App\Models\Quote::where('service_type_id', $serviceType->id)->exists();

        if ($usedByServices || $usedByQuotes) {
            $serviceType->update(['is_active' => false]);

            return response()->json([
                'deleted' => false, 'row' => $this->row($serviceType->fresh()),
                'message' => 'El tipo de servicio está en uso por ' . ($usedByServices ? 'servicios técnicos' : 'cotizaciones') . '; se desactivó en lugar de eliminarse.',
            ]);
        }
        $serviceType->delete();

        return response()->json(['deleted' => true, 'id' => $serviceType->id, 'message' => 'Tipo de servicio eliminado.']);
    }

    private function messages(): array
    {
        return [
            'code.regex' => 'La clave solo lleva mayúsculas, números y guiones (p. ej. SRV-MANT).',
            'code.unique' => 'Ya existe un tipo de servicio con esa clave.',
            'name.unique' => 'Ya existe un tipo de servicio con ese nombre.',
        ];
    }
}
