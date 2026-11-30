{{-- Medio de un mensaje de WhatsApp (LeadInboxController::whatsappMedia): imagen en miniatura con enlace,
     audio/video con reproductor y documento como enlace. La URL ya viene validada (solo http(s) o storage). --}}
@if (! empty($media['url']))
    <div class="lw-wa-media lw-wa-media--{{ $media['kind'] }}">
        @switch($media['kind'])
            @case('image')
                <a href="{{ $media['url'] }}" target="_blank" rel="noopener noreferrer" title="Ver imagen completa">
                    <img src="{{ $media['url'] }}" alt="Imagen recibida por WhatsApp" loading="lazy">
                </a>
                @break
            @case('audio')
                <audio controls preload="none" src="{{ $media['url'] }}"></audio>
                @break
            @case('video')
                <video controls preload="metadata" src="{{ $media['url'] }}"></video>
                <a class="lw-mini" href="{{ $media['url'] }}" target="_blank" rel="noopener noreferrer">Abrir video</a>
                @break
            @default
                <a class="lw-wa-doc" href="{{ $media['url'] }}" target="_blank" rel="noopener noreferrer">📄 {{ $media['name'] ?? 'Documento' }}</a>
        @endswitch
    </div>
@endif
