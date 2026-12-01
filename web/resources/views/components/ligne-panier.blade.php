{{-- Modèle cloné par panier.js. Les textes sont insérés avec textContent, jamais en HTML. --}}
@props(['modifiable' => false])

<li class="flex gap-3 py-4" data-ligne-panier>
    <div class="relative w-16 shrink-0 sm:w-20">
        <img data-photo alt="" class="block aspect-square w-full rounded-lg bg-neutral-100 object-contain" hidden>
        <svg data-dessin viewBox="0 0 200 200" class="block aspect-square w-full rounded-lg bg-neutral-100" aria-hidden="true">
            <path data-teinte d="M62 66h76l-6 92a8 8 0 0 1-8 7H76a8 8 0 0 1-8-7z"/>
            <rect data-teinte x="72" y="46" width="56" height="20" rx="5" opacity=".75"/>
            <rect x="78" y="92" width="44" height="40" rx="4" fill="#fff8ec"/>
        </svg>
        <span data-champ="pastille" class="absolute -right-2 -top-2 min-w-5 rounded-full bg-vert px-1 text-center text-xs font-bold text-white"></span>
    </div>
    <div class="min-w-0 flex-1 text-sm">
        <a data-champ="nom" class="font-semibold hover:underline"></a>
        <p data-champ="variante" class="text-xs text-neutral-600"></p>
        <p data-champ="prix" class="text-xs text-neutral-600"></p>
        <p data-champ="gros" class="text-xs font-semibold text-vert" hidden></p>
        <p data-champ="probleme" class="mt-1 text-xs font-semibold text-epice" hidden></p>
        @if ($modifiable)
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <div class="flex items-center rounded-full border border-neutral-300">
                    <button type="button" data-action="moins" class="px-3 py-1" aria-label="{{ __('Diminuer la quantité') }}">−</button>
                    <input data-action="quantite" type="number" min="1" inputmode="numeric" aria-label="{{ __('Quantité') }}" class="w-14 text-center text-sm">
                    <button type="button" data-action="plus" class="px-3 py-1" aria-label="{{ __('Augmenter la quantité') }}">+</button>
                </div>
                <button type="button" data-action="retirer" class="text-xs text-epice underline">{{ __('Retirer') }}</button>
            </div>
        @endif
    </div>
    <p data-champ="total" class="shrink-0 text-right text-sm font-bold"></p>
</li>
