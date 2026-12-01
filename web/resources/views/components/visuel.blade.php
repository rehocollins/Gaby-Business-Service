@props(['tint', 'libelle' => null, 'image' => null, 'alt' => '', 'decoratif' => false, 'priorite' => false])

{{-- Décoratif dans les listes : le nom du produit, juste à côté, suffit au lecteur d'écran. --}}
@if ($image)
    <img src="{{ $image }}" alt="{{ $decoratif ? '' : $alt }}" decoding="async"
         @if ($priorite) fetchpriority="high" @else loading="lazy" @endif
         {{ $attributes->merge(['class' => 'block aspect-square w-full bg-neutral-100 object-contain']) }}>
@else
    {{-- Image neutre, tant que le produit n'a pas de photo. --}}
    <svg viewBox="0 0 200 200" {{ $attributes->merge(['class' => 'block aspect-square w-full bg-neutral-100']) }}
         @if ($decoratif) aria-hidden="true" @else role="img" aria-label="{{ __('Image fictive') }}" @endif>
        <ellipse cx="100" cy="164" rx="52" ry="7" fill="#000" opacity=".07"/>
        <path d="M62 66h76l-6 92a8 8 0 0 1-8 7H76a8 8 0 0 1-8-7z" fill="{{ $tint }}"/>
        <rect x="72" y="46" width="56" height="20" rx="5" fill="{{ $tint }}" opacity=".75"/>
        <rect x="78" y="92" width="44" height="40" rx="4" fill="#fff8ec"/>
        <path d="M89 112h22M89 120h14" stroke="{{ $tint }}" stroke-width="4" stroke-linecap="round"/>
        <text x="100" y="188" text-anchor="middle" font-size="11" fill="#737373">{{ $libelle ?? __('Image fictive') }}</text>
    </svg>
@endif
