{{-- Vista para imprimir una conversación (cuerpos limpios; CSP sin scripts salvo el de imprimir). --}}
@php $U = \App\Http\Controllers\Backend\Mail\Support\MailUi::class; @endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="referrer" content="no-referrer">
<title>{{ $thread->subject ?: '(sin asunto)' }}</title>
<style>
    body { font: 13px/1.5 Arial, Helvetica, sans-serif; color: #111; margin: 24px; }
    h1 { font-size: 18px; margin: 0 0 16px; }
    .msg { border-top: 1px solid #ccc; padding: 12px 0 18px; page-break-inside: avoid; }
    .hdr { font-size: 12px; color: #333; margin-bottom: 10px; }
    .hdr b { display: inline-block; min-width: 52px; }
    .att { font-size: 12px; color: #555; margin-top: 8px; }
    img { max-width: 100%; height: auto; }
    @media print { body { margin: 0; } }
</style>
</head>
<body>
    <h1>{{ $thread->subject ?: '(sin asunto)' }}</h1>
    @foreach ($messages as $m)
        <div class="msg">
            <div class="hdr">
                <div><b>De:</b> {{ $U::address(['email' => $m->from_email, 'name' => $m->from_name]) }}</div>
                <div><b>Para:</b> {{ $U::addressList($m->to) }}</div>
                @if ($m->cc)<div><b>CC:</b> {{ $U::addressList($m->cc) }}</div>@endif
                <div><b>Fecha:</b> {{ $U::longDate($m->sent_at) }}</div>
                <div><b>Asunto:</b> {{ $m->subject }}</div>
            </div>
            <div class="body">{!! $render($m) !!}</div>
            @php $files = $m->attachments->where('is_inline', false); @endphp
            @if ($files->count())
                <div class="att">Adjuntos: {{ $files->map(fn ($a) => $a->filename . ' (' . $U::size($a->size) . ')')->implode(', ') }}</div>
            @endif
        </div>
    @endforeach
    <script nonce="{{ $nonce }}">window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>
</body>
</html>
