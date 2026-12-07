<?php

namespace App\Http\Controllers\Backend\Crm;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Tag;
use App\Support\ContactTags;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Etiquetas de la ficha del lead y del cliente (selector reutilizable x-erp.tag-picker).
 * Las etiquetas viven en el catálogo compartido `tags`: al escribir se sugieren las existentes y, si no
 * hay una igual, se crea («Crear «X»») con un color automático.
 */
class ContactTagController extends Controller
{
    /** Catálogo completo (o filtrado con ?q=) con cuántos leads y clientes usan cada etiqueta. */
    public function search(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->hasPermission('leads-inbox') || $user->hasPermission('clients')), 403, 'No tienes permiso para ver las etiquetas.');

        $q = ContactTags::key((string) $request->input('q', ''));
        $tags = Tag::withCount(['leads', 'customers'])->orderBy('name')->get()
            ->filter(fn (Tag $t) => $q === '' || str_contains(ContactTags::key($t->name), $q))
            ->take(200)
            ->map(fn (Tag $t) => ContactTags::payload($t) + [
                'leads'     => (int) $t->leads_count,
                'customers' => (int) $t->customers_count,
                'count'     => (int) $t->leads_count + (int) $t->customers_count,
            ])
            ->values();

        return response()->json(['tags' => $tags]);
    }

    /** Cambia el color de una etiqueta (se ve igual en todos los leads, clientes y negocios). */
    public function color(Request $request, Tag $tag): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->hasPermission('leads-inbox', 'edit') || $user->hasPermission('clients', 'edit')), 403, 'No tienes permiso para editar etiquetas.');

        $data = $request->validate(['color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/']], ['color.regex' => 'Color no válido.']);
        $tag->update(['color' => strtolower($data['color'])]);

        return response()->json(['ok' => true, 'tag' => ContactTags::payload($tag), 'message' => 'Color actualizado.']);
    }

    // ── Lead ────────────────────────────────────────────────────────────

    public function leadIndex(Lead $lead): JsonResponse
    {
        return $this->listing($lead->tags());
    }

    public function leadAttach(Request $request, Lead $lead): JsonResponse
    {
        return $this->attach($request, $lead->tags());
    }

    public function leadDetach(Lead $lead, Tag $tag): JsonResponse
    {
        return $this->detach($lead->tags(), $tag);
    }

    // ── Cliente ─────────────────────────────────────────────────────────

    public function customerIndex(Customer $customer): JsonResponse
    {
        return $this->listing($customer->tags());
    }

    public function customerAttach(Request $request, Customer $customer): JsonResponse
    {
        return $this->attach($request, $customer->tags());
    }

    public function customerDetach(Customer $customer, Tag $tag): JsonResponse
    {
        return $this->detach($customer->tags(), $tag);
    }

    // ── Comunes ─────────────────────────────────────────────────────────

    private function listing(BelongsToMany $relation): JsonResponse
    {
        return response()->json(['tags' => $this->current($relation)]);
    }

    /** Agrega una etiqueta existente (tag_id) o la busca/crea por nombre (name). */
    private function attach(Request $request, BelongsToMany $relation): JsonResponse
    {
        $data = $request->validate([
            'tag_id' => 'nullable|integer|exists:tags,id',
            'name'   => 'required_without:tag_id|nullable|string|max:120',
            'color'  => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ], [
            'name.required_without' => 'Escribe el nombre de la etiqueta.',
            'color.regex'           => 'Color no válido.',
        ]);

        $created = false;
        if (! empty($data['tag_id'])) {
            $tag = Tag::findOrFail($data['tag_id']);
        } else {
            $name = ContactTags::clean((string) $data['name']);
            if ($name === '') {
                return response()->json(['message' => 'Escribe el nombre de la etiqueta.', 'errors' => ['name' => ['Escribe el nombre de la etiqueta.']]], 422);
            }
            [$tag, $created] = ContactTags::findOrCreate($name, $data['color'] ?? null);
        }

        $already = $relation->getParent()->tags()->where('tags.id', $tag->id)->exists();
        if (! $already) {
            $relation->attach($tag->id);
        }

        return response()->json([
            'ok'      => true,
            'created' => $created,
            'tag'     => ContactTags::payload($tag),
            'tags'    => $this->current($relation),
            'message' => $already ? 'Ya tenía la etiqueta «' . $tag->name . '».' : ($created ? 'Etiqueta «' . $tag->name . '» creada.' : 'Etiqueta agregada.'),
        ], $created ? 201 : 200);
    }

    private function detach(BelongsToMany $relation, Tag $tag): JsonResponse
    {
        $relation->detach($tag->id);

        return response()->json(['ok' => true, 'tags' => $this->current($relation), 'message' => 'Etiqueta quitada.']);
    }

    private function current(BelongsToMany $relation): array
    {
        return $relation->getParent()->tags()->get(['tags.id', 'tags.name', 'tags.color'])
            ->map(fn (Tag $t) => ContactTags::payload($t))->values()->all();
    }
}
