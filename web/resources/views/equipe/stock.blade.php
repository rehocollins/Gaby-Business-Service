<x-equipe :titre="__('Stock en ligne')">
    <p class="mt-1 text-sm text-neutral-600">{{ __('Réserve réservée à la vente en ligne, distincte du stock de la boutique physique.') }}</p>

    <form method="get" class="mt-4 flex flex-wrap items-end gap-3">
        <label class="text-sm font-semibold">{{ __('Produit ou référence') }}
            <input name="q" type="search" maxlength="80" value="{{ $search }}" class="saisie">
        </label>
        <label class="flex items-center gap-2 pb-3 text-sm">
            <input type="checkbox" name="alerte" value="1" @checked($low)>
            {{ __('Seulement les stocks bas') }}
        </label>
        <button class="bouton-secondaire !py-2.5">{{ __('Filtrer') }}</button>
    </form>

    <ul class="mt-4 space-y-2">
        @forelse ($variants as $v)
            @php
                $bas = $v->active && $v->stock <= $v->low_stock_threshold;
                // shortcut: le bocal est plein à 4 fois le seuil d'alerte (pas de contenance connue) ; à revoir si une capacité est saisie un jour.
                $niveau = $v->low_stock_threshold > 0 ? min(100, (int) round($v->stock / (4 * $v->low_stock_threshold) * 100)) : ($v->stock > 0 ? 100 : 0);
            @endphp
            <li>
                <a href="{{ route('staff.variant', $v->id) }}" class="bloc flex items-center justify-between gap-3 bg-white !p-3 text-sm hover:border-vert">
                    <span>
                        <strong>{{ $v->product_name }}</strong>
                        <span class="block text-neutral-600">{{ $v->label }}{{ $v->sku ? ' · '.$v->sku : '' }}{{ $v->active ? '' : ' · '.__('non proposée') }}</span>
                    </span>
                    <span class="flex shrink-0 items-center gap-2">
                        @if ($bas)
                            <span class="rounded-full bg-epice px-3 py-1 text-xs font-semibold text-white">{{ $v->stock == 0 ? __('Rupture') : __('Stock bas') }}</span>
                        @endif
                        <span class="bocal" aria-hidden="true"><span class="bocal-epice {{ $bas ? 'bg-epice bocal-alerte' : 'bg-or' }}" style="height: {{ $niveau }}%"></span></span>
                        <strong class="w-10 text-right text-lg">{{ $v->stock }}</strong>
                    </span>
                </a>
            </li>
        @empty
            <li class="bloc bg-white text-sm text-neutral-600">{{ __('Aucune variante à afficher.') }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $variants->links() }}</div>
</x-equipe>
