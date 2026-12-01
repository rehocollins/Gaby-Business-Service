<x-equipe :titre="__('Produits')">
    <div class="mt-4 flex flex-wrap items-end justify-between gap-3">
        <form method="get" class="flex flex-wrap items-end gap-2">
            <label class="text-sm font-semibold">{{ __('Nom') }}
                <input name="q" type="search" maxlength="80" value="{{ $search }}" class="saisie">
            </label>
            <label class="text-sm font-semibold">{{ __('État') }}
                <select name="etat" class="saisie">
                    <option value="">{{ __('Tous') }}</option>
                    <option value="publie" @selected($state === 'publie')>{{ __('Publiés') }}</option>
                    <option value="brouillon" @selected($state === 'brouillon')>{{ __('Non publiés') }}</option>
                </select>
            </label>
            <button class="bouton-secondaire !py-2.5">{{ __('Filtrer') }}</button>
        </form>
        <span class="flex flex-wrap gap-2">
            <a href="{{ route('staff.import') }}" class="bouton-secondaire">{{ __('Importer') }}</a>
            <a href="{{ route('staff.products.create') }}" class="bouton-principal">{{ __('Nouveau produit') }}</a>
        </span>
    </div>

    <p class="mt-4 text-sm text-neutral-600">{{ __(':n produit(s)', ['n' => $products->total()]) }}</p>
    <ul class="mt-2 space-y-4 sm:space-y-2">
        @forelse ($products as $product)
            <li class="flex flex-col gap-1 sm:flex-row sm:items-center sm:gap-2">
                <a href="{{ route('staff.product', $product->id) }}" class="bloc flex min-w-0 flex-wrap items-center justify-between gap-2 bg-white !p-3 text-sm hover:border-vert sm:flex-1">
                    <span class="flex min-w-0 items-center gap-3">
                    @if ($product->photo)
                        <img src="{{ \App\Domain\Catalog\ProductPhotos::urls($product->photo)['thumb'] }}" alt="" loading="lazy" class="size-12 shrink-0 rounded-lg bg-neutral-100 object-contain">
                    @else
                        <span class="grid size-12 shrink-0 place-items-center rounded-lg bg-neutral-100 text-center text-[10px] text-neutral-500">{{ __('Sans photo') }}</span>
                    @endif
                    <span>
                        <strong>{{ $product->name }}</strong>
                        <span class="block text-neutral-600">{{ $tree->path((int) $product->primary_category_id) }}</span>
                    </span>
                    </span>
                    <span class="flex items-center gap-3">
                        <span>{{ __(':v variante(s) · stock :s', ['v' => $product->active_variants, 's' => $product->stock]) }}</span>
                        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $product->published ? 'bg-vert text-white' : 'bg-neutral-200' }}">{{ $product->published ? __('Publié') : __('Non publié') }}</span>
                    </span>
                </a>
                <a href="{{ route('staff.product.share', $product->id) }}" class="bouton-secondaire shrink-0 self-end bg-white !py-1.5 text-sm sm:self-center">{{ __('Partager') }}<span class="sr-only"> {{ $product->name }}</span></a>
            </li>
        @empty
            <li class="bloc bg-white text-sm text-neutral-600">{{ __('Aucun produit.') }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $products->links() }}</div>
</x-equipe>
