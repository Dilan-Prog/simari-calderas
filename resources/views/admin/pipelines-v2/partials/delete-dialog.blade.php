{{--
    Pipelines v2 · Diálogo Eliminar (VentasCRM-pipeline.dc.html, M.eliminar = {modo:'definitivo',
    alternativa:'Desactivar el pipeline', confirmarCon:'name'}). Lo incluyen el listado y la ficha; el diálogo lo
    pinta pipelines-delete.js:  window.PipelinesDelete.open({ ids: [..], onDone: function (res) {} })
    res = {deleted: [ids], deactivated: [ids]}
--}}
@php
    $pdUser = auth()->user();
    $pdBase = rtrim(route('admin.pipelines-v2.index'), '/');
@endphp
<div hidden data-pipelines-delete
     data-url-deps="{{ $pdBase }}/__ID__/dependencias"
     data-url-destroy="{{ $pdBase }}/__ID__"
     data-url-bulk="{{ route('admin.pipelines-v2.bulk') }}"
     data-url-f4="{{ route('admin.pipelines-v2.f4', ['entity' => 'pipelines']) }}"
     data-can-edit="{{ $pdUser && $pdUser->hasPermission('pipeline', 'edit') ? '1' : '0' }}"
     data-can-delete="{{ $pdUser && $pdUser->hasPermission('pipeline', 'delete') ? '1' : '0' }}"></div>

@once
    @push('scripts')
        <script src="{{ asset('js/admin/sap/pipelines-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/pipelines-delete.js')) }}"></script>
    @endpush
@endonce
