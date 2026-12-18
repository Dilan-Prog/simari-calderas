<?php

namespace App\Http\Controllers\Backend\ClientsV2;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Rules\EmailNotPortalMember;
use App\Support\ActivityContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Contactos de un cliente (pestaña Contactos de la ficha v2, modo Editar). Decisión D1: el contacto
 * principal es espejo de first_name/last_name/email/phone del cliente; para cambiarlo se guarda el
 * cliente (Customer::booted() copia los datos al contacto). El principal no se puede eliminar.
 */
class ContactController extends Controller
{
    public function store(Request $request, Customer $customer): JsonResponse
    {
        $d = $this->validated($request);
        $contact = ActivityContext::run('ficha', function () use ($customer, $d) {
            $contact = CustomerContact::create([
                'customer_id' => $customer->id, 'name' => $d['name'], 'position' => $d['position'],
                'email' => $d['email'], 'phone' => $d['phone'], 'is_primary' => false,
                'sort_order' => (int) CustomerContact::where('customer_id', $customer->id)->max('sort_order') + 1,
            ]);
            if ($d['is_primary']) {
                $this->makePrimary($customer, $contact);
            }

            return $contact;
        });

        return response()->json(['ok' => true, 'message' => 'Contacto agregado: ' . $contact->name, 'id' => $contact->id], 201);
    }

    public function update(Request $request, Customer $customer, CustomerContact $contact): JsonResponse
    {
        $this->owns($customer, $contact);
        $d = $this->validated($request);

        ActivityContext::run('ficha', function () use ($customer, $contact, $d) {
            if ($contact->is_primary) {
                // El principal se edita guardando el cliente; el cargo vive solo en el contacto.
                $this->checkCustomerEmail($customer, $d['email']);
                $this->fillCustomerFrom($customer, $d['name'], $d['email'], $d['phone']);
                $contact->refresh()->update(['position' => $d['position']]);

                return;
            }
            $contact->update(['name' => $d['name'], 'position' => $d['position'], 'email' => $d['email'], 'phone' => $d['phone']]);
            if ($d['is_primary']) {
                $this->makePrimary($customer, $contact->fresh());
            }
        });

        return response()->json(['ok' => true, 'message' => 'Contacto guardado: ' . $d['name']]);
    }

    public function setPrimary(Customer $customer, CustomerContact $contact): JsonResponse
    {
        $this->owns($customer, $contact);
        if (!$contact->is_primary) {
            ActivityContext::run('ficha', fn () => $this->makePrimary($customer, $contact));
        }

        return response()->json(['ok' => true, 'message' => $contact->name . ' ahora es el contacto principal']);
    }

    public function destroy(Customer $customer, CustomerContact $contact): JsonResponse
    {
        $this->owns($customer, $contact);
        if ($contact->is_primary) {
            return response()->json(['message' => 'El contacto principal no se puede eliminar. Primero haz principal a otro contacto.'], 422);
        }
        $name = $contact->name;
        ActivityContext::run('ficha', fn () => $contact->delete());

        return response()->json(['ok' => true, 'message' => 'Contacto eliminado: ' . $name]);
    }

    // ── Internos ───────────────────────────────────────────────────────────

    private function owns(Customer $customer, CustomerContact $contact): void
    {
        abort_unless((int) $contact->customer_id === (int) $customer->id, 404);
    }

    private function validated(Request $request): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'position' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'max:150', 'regex:/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_primary' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'El nombre del contacto es obligatorio.',
            'email.regex' => 'El correo no es válido: falta el dominio completo (ej. @empresa.com.mx).',
            'max' => 'Este campo admite como máximo :max caracteres.',
        ]);

        return [
            'name' => preg_replace('/\s+/u', ' ', trim($d['name'])),
            'position' => trim((string) ($d['position'] ?? '')) ?: null,
            'email' => ($e = mb_strtolower(trim((string) ($d['email'] ?? '')))) !== '' ? $e : null,
            'phone' => trim((string) ($d['phone'] ?? '')) ?: null,
            'is_primary' => (bool) ($d['is_primary'] ?? false),
        ];
    }

    /** El correo del principal pasa a customers.email: único y no de un usuario del portal. */
    private function checkCustomerEmail(Customer $customer, ?string $email): void
    {
        if ($email === null) {
            return;
        }
        if (Customer::where('email', $email)->where('id', '!=', $customer->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'Este correo ya pertenece a otro cliente. El contacto principal usa el correo del cliente.']);
        }
        if (EmailNotPortalMember::taken($email)) {
            throw ValidationException::withMessages(['email' => EmailNotPortalMember::MESSAGE]);
        }
    }

    private function makePrimary(Customer $customer, CustomerContact $contact): void
    {
        $this->checkCustomerEmail($customer, $contact->email);
        DB::transaction(function () use ($customer, $contact) {
            CustomerContact::where('customer_id', $customer->id)->where('is_primary', true)->where('id', '!=', $contact->id)->get()
                ->each(fn ($old) => $old->update(['is_primary' => false]));
            $contact->update(['is_primary' => true, 'sort_order' => 0]);
            $this->fillCustomerFrom($customer, $contact->name, $contact->email, $contact->phone);
        });
    }

    private function fillCustomerFrom(Customer $customer, string $name, ?string $email, ?string $phone): void
    {
        $parts = explode(' ', $name, 2);
        $customer->first_name = $parts[0];
        $customer->last_name = $parts[1] ?? '';
        $customer->email = $email;
        $customer->phone = $phone ?: (string) $customer->phone; // phone es NOT NULL
        $customer->save();
    }
}
