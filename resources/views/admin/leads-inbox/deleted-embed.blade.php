{{-- Respuesta de "Eliminar lead" dentro de la Ficha del lead del Embudo (iframe embed=1): recarga el tablero. --}}
<!doctype html>
<html lang="es-MX"><head><meta charset="utf-8"><title>Lead eliminado</title>
<style>body{font-family:Inter,system-ui,sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;color:#374151;font-size:14px}</style>
</head><body>
<p>{{ $message }} Actualizando…</p>
<script>
try { if (window.parent && window.parent !== window) { window.parent.location.reload(); } else { location.href = @json(route('admin.leads-inbox.index')); } }
catch (e) { location.href = @json(route('admin.leads-inbox.index')); }
</script>
</body></html>
