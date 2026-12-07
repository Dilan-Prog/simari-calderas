{{-- Chips de etiquetas de un miembro. Recibe $tags: [['id','name','color'], ...] --}}
@foreach ($tags as $t)
    @php $c = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) ($t['color'] ?? '')) ? $t['color'] : '#9ca3af'; @endphp
    <span class="aud-tag"><i style="background: {{ $c }}"></i>{{ $t['name'] }}</span>
@endforeach
