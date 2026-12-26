{{-- Vista previa en Google (k: 'seo' del diseño). $url, $title, $desc; catalog-ficha.js la actualiza al escribir. --}}
<div class="lgx-goo" data-goo>
    <span class="lgx-goo__u" data-goo-u>{{ $url }}</span>
    <span class="lgx-goo__t" data-goo-t>{{ $title }}</span>
    <span class="lgx-goo__d" data-goo-d>{{ \Illuminate\Support\Str::limit(trim(strip_tags((string) $desc)), 157, '…') ?: 'Sin descripción: Google elegirá un texto de la página.' }}</span>
</div>
