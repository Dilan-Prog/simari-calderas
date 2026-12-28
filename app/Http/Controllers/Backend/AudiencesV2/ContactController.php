<?php

namespace App\Http\Controllers\Backend\AudiencesV2;

use App\Http\Controllers\Controller;
use App\Models\Audience;
use App\Models\AudienceMember;
use App\Models\Customer;
use App\Models\Lead;
use App\Services\AudienceBuilder;
use App\Services\AudienceMembership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tarjeta «Audiencias» de la ficha del cliente y del lead: en cuáles está, agregarlo a las personalizadas y quitarlo.
 * El cliente y sus leads son la misma persona: si uno está en la audiencia, la tarjeta de los dos lo dice.
 */
class ContactController extends Controller
{
    public function index(Request $request, string $type, int $id, AudienceBuilder $builder): JsonResponse
    {
        [$customer, $leadIds] = $this->person($request, $type, $id);
        $manual = AudienceMembership::audienceIdsOf($customer?->id, $leadIds);

        $items = Audience::query()->orderBy('name')->get()
            ->filter(fn (Audience $a) => $a->isManual() ? in_array((int) $a->id, $manual, true)
                // Una regla dañada no debe tumbar la tarjeta: se reporta y esa audiencia se omite.
                : rescue(fn () => ($customer && $builder->customerQuery($a->spec())?->whereKey($customer->id)->exists())
                    || ($leadIds && $builder->leadQuery($a->spec())?->whereIn('leads.id', $leadIds)->exists()), false))
            ->sortBy(fn (Audience $a) => $a->isManual() ? 0 : 1)
            ->map(fn (Audience $a) => ['id' => $a->id, 'name' => $a->name, 'manual' => $a->isManual(), 'url' => Shape::showUrl($a->id)])
            ->values();

        return response()->json(['items' => $items, 'canEdit' => $this->canEdit($request, $type)]);
    }

    /** Lista F4: audiencias personalizadas donde todavía no está. */
    public function options(Request $request, string $type, int $id): JsonResponse
    {
        [$customer, $leadIds] = $this->person($request, $type, $id);
        $rows = Audience::query()->manual()->whereNotIn('id', AudienceMembership::audienceIdsOf($customer?->id, $leadIds))
            ->withCount('members')->orderBy('name')->get()->map(fn (Audience $a) => self::row($a, (int) $a->members_count));
        $canCreate = $request->user()->hasPermission('audiences', 'create');

        return response()->json([
            'columns' => [['key' => 'name', 'label' => 'Audiencia'], ['key' => 'members', 'label' => 'Miembros', 'type' => 'number', 'width' => '96px']],
            'rows' => $rows,
            'meta' => ['title' => 'Agregar a audiencia', 'noun' => ['audiencia', 'audiencias'], 'placeholder' => 'Buscar o crear una audiencia…'],
            'allowCreate' => $canCreate,
            'createUrl' => route('admin.audiences-v2.contact.create'),
            'createFields' => $canCreate ? [['key' => 'name', 'label' => 'Audiencia nueva', 'required' => true, 'maxlength' => 150]] : null,
        ]);
    }

    /** «+» de la lista: audiencia personalizada nueva, todavía sin miembros. */
    public function create(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150']], ['name.required' => 'Escribe el nombre de la audiencia.']);
        $name = trim(preg_replace('/\s+/u', ' ', $data['name']));
        if (Audience::query()->pluck('name')->contains(fn ($n) => Shape::norm((string) $n) === Shape::norm($name))) {
            return response()->json(['message' => 'Ya existe una audiencia con ese nombre.', 'errors' => ['name' => ['Ya existe una audiencia con ese nombre.']]], 422);
        }
        $a = Audience::create(['name' => $name, 'type' => Audience::TYPE_MANUAL, 'entity' => 'leads', 'match' => 'all', 'rules' => [], 'created_by' => $request->user()->id]);

        return response()->json(['row' => self::row($a, 0)], 201);
    }

    public function add(Request $request, string $type, int $id): JsonResponse
    {
        abort_unless($this->canEdit($request, $type), 403);
        $data = $request->validate(['audience_ids' => ['required', 'array', 'min:1', 'max:50'], 'audience_ids.*' => ['integer']], ['audience_ids.required' => 'Elige al menos una audiencia.']);
        [$customer, $leadIds] = $this->person($request, $type, $id);
        $already = AudienceMembership::audienceIdsOf($customer?->id, $leadIds);

        $names = [];
        foreach (Audience::query()->manual()->whereIn('id', array_diff($data['audience_ids'], $already))->orderBy('name')->get() as $a) {
            $type === 'cliente'
                ? AudienceMembership::addCustomers($a, [$id], 'ficha_cliente', $request->user())
                : AudienceMembership::add($a, [$id], 'ficha_lead', $request->user());
            $names[] = $a->name;
        }

        return response()->json(['ok' => true, 'message' => $names ? 'Agregado a «' . implode('», «', $names) . '»' : 'Ya estaba en esa audiencia']);
    }

    public function remove(Request $request, string $type, int $id, Audience $audience): JsonResponse
    {
        abort_unless($this->canEdit($request, $type), 403);
        if (! $audience->isManual()) {
            return response()->json(['message' => '«' . $audience->name . '» se arma con reglas: para que salga, cambia las reglas o sus datos.'], 422);
        }
        [$customer, $leadIds] = $this->person($request, $type, $id);
        AudienceMembership::remove($audience, $leadIds);
        if ($customer) {
            AudienceMembership::removeCustomers($audience, [$customer->id]);
        }

        return response()->json(['ok' => true, 'message' => 'Se quitó de «' . $audience->name . '»']);
    }

    /** @return array{0: ?Customer, 1: int[]} el cliente y sus leads */
    private function person(Request $request, string $type, int $id): array
    {
        abort_unless($request->user()->hasPermission($type === 'cliente' ? 'clients' : 'leads-inbox', 'view'), 403);
        if ($type === 'cliente') {
            $customer = Customer::findOrFail($id);
            $leadIds = [];
        } else {
            $lead = Lead::findOrFail($id);
            $customer = $lead->customer_id ? Customer::find($lead->customer_id) : null;
            $leadIds = [(int) $lead->id];
        }
        if ($customer) {
            $leadIds = array_values(array_unique(array_merge($leadIds, Lead::where('customer_id', $customer->id)->pluck('id')->map(fn ($v) => (int) $v)->all())));
        }

        return [$customer, $leadIds];
    }

    private function canEdit(Request $request, string $type): bool
    {
        return $request->user()->hasPermission('audiences', 'edit') && ($type === 'lead' || AudienceMember::supportsCustomers());
    }

    private static function row(Audience $a, int $members): array
    {
        return ['id' => $a->id, 'label' => $a->name, 'name' => $a->name, 'members' => $members];
    }
}
