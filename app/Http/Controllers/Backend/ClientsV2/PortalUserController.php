<?php

namespace App\Http\Controllers\Backend\ClientsV2;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerPortalRole;
use App\Models\CustomerPortalUser;
use App\Services\Portal\PortalRoleDefaults;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/**
 * «+ Nuevo usuario» de la pestaña Portal (ficha v2, modo Editar): el personal da de alta a un usuario del
 * equipo del cliente. Mismas reglas que el portal (Customers\TeamController::storeUser): correo único entre
 * usuarios del equipo Y titulares (customers), rol de ESTE cliente, contraseña de 8+ caracteres.
 * Activar/desactivar, cambiar contraseña y eliminar usan las rutas existentes admin.clients.portal-users.*.
 */
class PortalUserController extends Controller
{
    public function store(Request $request, Customer $customer): JsonResponse
    {
        // Si el titular nunca abrió «Usuarios y roles», se crean los roles predeterminados (igual que el portal).
        PortalRoleDefaults::ensureFor($customer);
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        // Sin roles todavía, la ficha ofrece los predeterminados por nombre («n:Administrador del portal»).
        $rid = (string) $request->input('role_id');
        if (str_starts_with($rid, 'n:')) {
            $request->merge(['role_id' => CustomerPortalRole::where('customer_id', $customer->id)->where('name', substr($rid, 2))->value('id')]);
        }

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', function ($attribute, $value, $fail) {
                $inCustomers = Customer::whereRaw('LOWER(email) = ?', [$value])->exists();
                $inMembers = CustomerPortalUser::whereRaw('LOWER(email) = ?', [$value])->exists();
                if ($inCustomers || $inMembers) {
                    $fail('Este correo ya está registrado.');
                }
            }],
            'phone' => ['nullable', 'string', 'max:30'],
            'role_id' => ['required', 'integer', function ($attribute, $value, $fail) use ($customer) {
                if (!CustomerPortalRole::where('id', $value)->where('customer_id', $customer->id)->exists()) {
                    $fail('Selecciona un rol válido.');
                }
            }],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ], [
            'required' => 'El campo :attribute es obligatorio.',
            'max' => 'El campo :attribute no puede tener más de :max caracteres.',
            'email.email' => 'Escribe un correo electrónico válido.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
        ], [
            'first_name' => 'nombre', 'last_name' => 'apellido', 'email' => 'correo electrónico',
            'phone' => 'teléfono', 'role_id' => 'rol', 'password' => 'contraseña',
        ]);

        $member = CustomerPortalUser::create([
            'customer_id' => $customer->id,
            'role_id' => (int) $data['role_id'],
            'first_name' => trim($data['first_name']),
            'last_name' => trim($data['last_name'] ?? ''),
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'status' => 'active',
        ]);

        return response()->json(['ok' => true, 'id' => $member->id, 'message' => 'Usuario del portal creado: ' . $member->full_name], 201);
    }
}
