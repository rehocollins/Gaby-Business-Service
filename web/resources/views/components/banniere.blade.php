@props(['image'])

{{-- Image de catégorie, avec du texte écrit par-dessus. Le texte vient du contenu : l’image est décorative. --}}
<div {{ $attributes->class('relative overflow-hidden rounded-2xl bg-vert') }}>
    <img src="{{ $image['large'] }}" srcset="{{ $image['thumb'] }} 800w, {{ $image['large'] }} 1600w" sizes="(min-width: 768px) 60vw, 100vw"
         alt="" class="absolute inset-0 h-full w-full object-cover">
    {{-- Voile sombre : le texte reste lisible quelle que soit l’image. --}}
    <div class="absolute inset-0 bg-linear-to-t from-black/80 via-black/35 to-transparent"></div>
    <div class="absolute inset-x-0 bottom-0 p-4 text-white md:p-6">{{ $slot }}</div>
</div>
