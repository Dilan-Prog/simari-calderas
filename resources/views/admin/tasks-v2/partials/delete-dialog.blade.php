{{--
    Eliminar — Tareas v2. Lo incluyen la ficha (ficha/show) y la vista general (LIST, borrado de una fila).
    El diálogo lo arma public/js/admin/sap/tasks-delete.js:
      window.TasksDelete.open({id, folio, title, onDone})
        → GET dependencias (solo avisos: notas y movimientos, contador «Tareas vencidas» del lead, «Eliminada por …»),
          «Completar en su lugar» (recomendado) o «Eliminar» (papelera lógica), toast con «Deshacer» → POST restaurar.
        onDone({kind: 'deleted'|'restored'|'completed', id, task?}).
    Reutiliza el estilo del diálogo de eliminar del sistema (deals-io.css, clases dv2-del). Se carga una sola vez.
--}}
@php
    $tv2DelTpl = fn (string $name) => str_replace('999999999', '__ID__', route($name, 999999999));
@endphp
<div id="tasksV2DeleteConfig" hidden
     data-dependencies-url="{{ $tv2DelTpl('admin.tasks-v2.dependencies') }}"
     data-destroy-url="{{ $tv2DelTpl('admin.tasks-v2.destroy') }}"
     data-restore-url="{{ $tv2DelTpl('admin.tasks-v2.restore') }}"
     data-complete-url="{{ $tv2DelTpl('admin.tasks-v2.complete') }}"
     data-index-url="{{ route('admin.tasks-v2.index') }}"></div>

@pushOnce('styles', 'dv2-io-css')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/deals-io.css') }}?v={{ @filemtime(public_path('css/admin/sap/deals-io.css')) }}">
@endPushOnce
@pushOnce('scripts', 'tv2-delete-js')
    <script src="{{ asset('js/admin/sap/tasks-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/tasks-delete.js')) }}"></script>
@endPushOnce
