{{-- Documento del iframe aislado con el cuerpo de un correo (sin scripts; CSP y sandbox en la respuesta). --}}
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="referrer" content="no-referrer">
<base target="_blank">
<style>
    html, body { margin: 0; padding: 0; background: #fff; }
    body { font: 14px/1.55 -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; color: #1f2328; padding: 2px 2px 8px; overflow-wrap: anywhere; word-wrap: break-word; }
    img { max-width: 100%; height: auto; }
    pre { white-space: pre-wrap; }
    a { color: #c2410c; }
    blockquote { margin: 0 0 0 .8ex; border-left: 2px solid #d0d7de; padding-left: 1ex; color: #57606a; }
    .mail-remote-blocked, [data-mx-blocked] { display: inline-block; min-width: 16px; min-height: 16px; background: #f0f1f3; }
</style>
</head>
<body>{!! $content !!}</body>
</html>
