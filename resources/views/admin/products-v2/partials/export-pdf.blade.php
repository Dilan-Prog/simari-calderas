{{-- PDF del panel «Exportar productos» (vista SAP): solo las columnas elegidas. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Productos</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #111; }
        h1 { font-size: 14px; margin: 0 0 4px; }
        p { margin: 0 0 8px; color: #555; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #f97316; color: #fff; text-align: left; padding: 4px; font-size: 8.5px; }
        td { border-bottom: 1px solid #e5e7eb; padding: 3px 4px; vertical-align: top; }
    </style>
</head>
<body>
    <h1>Productos</h1>
    <p>{{ count($rows) }} productos · generado el {{ now()->format('d/m/Y H:i') }}</p>
    <table>
        @if (count($headings))
            <thead><tr>@foreach ($headings as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
        @endif
        <tbody>
            @foreach ($rows as $row)
                <tr>@foreach ($row as $cell)<td>{{ is_float($cell) ? number_format($cell, 2) : $cell }}</td>@endforeach</tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
