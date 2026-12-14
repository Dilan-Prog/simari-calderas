{{-- Negocios v2 · «Agendar tarea» (FICHA). Expone DealsV2.openTaskDialog(dealId, {onDone}) — deals-task.js.
     Campos: Título*, Vence (fecha SAP DD/MM/AAAA + hora), Prioridad, Responsable (F4 de usuarios), Descripción. Crea una tarea del
     módulo Tareas ligada al negocio (POST admin.deals-v2.tasks.store). Quien incluye este parcial no necesita nada más:
     trae su configuración, su CSS y su JS (deals-task.js se protege contra cargas dobles). --}}
@once
    @php $me = auth()->user(); @endphp
    <script>
        window.DV2_TASK_CONFIG = {
            storeUrl: @json(url('/admin/negocios-v2/__ID__/tareas')),
            ownersUrl: @json(route('admin.deals-v2.f4', 'owners')),
            me: @json($me ? ['id' => (string) $me->id, 'label' => trim($me->first_name . ' ' . $me->last_name)] : null),
            priorities: @json(\App\Models\Task::PRIORITIES)
        };
    </script>
    <style>
        .dv2t { display: flex; flex-direction: column; gap: 14px; font-family: Inter, var(--sap-font, sans-serif); }
        .dv2t__f { display: flex; flex-direction: column; gap: 6px; }
        .dv2t__l { font-size: 12.5px; font-weight: 600; color: #374151; }
        .dv2t__l .dv2t__req { color: #b91c1c; }
        .dv2t__in { box-sizing: border-box; width: 100%; height: 38px; border: 1px solid #d4d7dc; border-radius: 8px; padding: 0 10px; font: 400 13.5px Inter, sans-serif; color: #17191c; background: #ffffff; }
        .dv2t__in:focus { outline: none; border-color: #f97316; box-shadow: 0 0 0 3px rgba(249, 115, 22, .18); }
        textarea.dv2t__in { height: auto; padding: 8px 10px; line-height: 1.5; resize: vertical; }
        .dv2t__row { display: grid; grid-template-columns: minmax(0, 1fr) 120px; gap: 10px; }
        .dv2t__seg { display: inline-flex; height: 38px; border: 1px solid #d4d7dc; border-radius: 8px; padding: 3px; background: #f8f9fa; gap: 3px; box-sizing: border-box; }
        .dv2t__seg button { border: 0; border-radius: 6px; padding: 0 14px; background: transparent; font: 500 12.5px Inter, sans-serif; color: #374151; cursor: pointer; }
        .dv2t__seg button[aria-checked="true"] { background: #ffffff; color: #c2410c; font-weight: 700; box-shadow: 0 1px 2px rgba(20, 21, 22, .12); }
        .dv2t__owner { position: relative; }
        .dv2t__owner .dv2t__in { padding-right: 40px; cursor: pointer; }
        .dv2t__owner button { position: absolute; right: 1px; top: 1px; bottom: 1px; width: 30px; border: 0; border-left: 1px solid #e6e8eb; border-radius: 0 7px 7px 0; background: #f8f9fa; color: #4b5563; display: flex; align-items: center; justify-content: center; cursor: pointer; }
        .dv2t__in.is-err { border: 2px solid #b91c1c; }
        .dv2t__msg { font-size: 12px; font-weight: 500; color: #b91c1c; }
        /* Vence: campo de fecha SAP (data-sap-date → sap-datepicker.js), DD/MM/AAAA con calendario. */
        .dv2t .sap-dp__display { height: 38px; border: 1px solid #d4d7dc; border-radius: 8px; font: 400 13.5px Inter, sans-serif; }
        .dv2t .sap-dp__btn { width: 30px; border-radius: 0 7px 7px 0; }
    </style>
@endonce
@once
    @push('scripts')
        <script src="{{ asset('js/admin/sap/deals-task.js') }}?v={{ @filemtime(public_path('js/admin/sap/deals-task.js')) }}"></script>
    @endpush
@endonce
