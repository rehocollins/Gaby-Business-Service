<x-mise-en-page :titre="$title" :recherche="$query">
    <div class="conteneur">
        <x-fil-ariane :chemin="$path" :dernier="$node ? null : $title"/>

        @if ($node && $node['image'])
            <x-banniere :image="$node['image']" class="aspect-[2/1] md:aspect-[4/1]">
                <h1 class="text-2xl font-bold md:text-3xl">{{ $title }}</h1>
            </x-banniere>
        @else
            <h1 class="text-2xl font-bold">{{ $title }}</h1>
        @endif

        @if ($node && $node['children'])
            <ul class="mt-3 flex flex-wrap gap-2" aria-label="{{ __('Sous-catégories') }}">
                @foreach ($node['children'] as $enfant)
                    <li><a href="{{ route('category', $enfant['slug']) }}" class="pastille hover:border-vert">{{ $enfant['name'] }}</a></li>
                @endforeach
            </ul>
        @endif

        <div class="mt-5 gap-8 lg:flex">
            <aside class="shrink-0 lg:w-56">
                <form method="get" class="flex flex-wrap items-end gap-4 rounded-xl bg-creme p-4 lg:flex-col lg:items-stretch">
                    @if ($query !== '')
                        <input type="hidden" name="q" value="{{ $query }}">
                    @endif
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="dispo" value="1" @checked($availableOnly) class="size-4 accent-vert">
                        {{ __('En stock seulement') }}
                    </label>
                    <label class="text-sm">
                        {{ __('Trier') }}
                        <select name="tri" class="mt-1 block w-full rounded-lg border border-neutral-300 bg-white p-2">
                            <option value="">{{ __('Par défaut') }}</option>
                            <option value="prix-asc" @selected($sort === 'prix-asc')>{{ __('Prix croissant') }}</option>
                            <option value="prix-desc" @selected($sort === 'prix-desc')>{{ __('Prix décroissant') }}</option>
                        </select>
                    </label>
                    <button class="bouton-secondaire bg-white">{{ __('Appliquer') }}</button>
                </form>
            </aside>

            <section class="mt-5 min-w-0 flex-1 lg:mt-0">
                <p class="text-sm text-neutral-600">{{ $products->total() > 1 ? __(':n produits', ['n' => $products->total()]) : __(':n produit', ['n' => $products->total()]) }}</p>
                @if ($products->isNotEmpty())
                    <div class="grille-longue mt-3 grid grid-cols-2 gap-x-4 gap-y-8 md:grid-cols-3 xl:grid-cols-4">
                        @foreach ($products as $produit)
                            <x-carte-produit :produit="$produit"/>
                        @endforeach
                    </div>
                    @if ($products->hasPages())
                        <nav class="mt-8 flex items-center justify-between gap-4 text-sm" aria-label="Pages">
                            @if ($products->previousPageUrl())
                                <a href="{{ $products->previousPageUrl() }}" rel="prev" class="bouton-secondaire">← {{ __('Précédent') }}</a>
                            @else <span></span> @endif
                            <span>{{ __('Page :a sur :b', ['a' => $products->currentPage(), 'b' => $products->lastPage()]) }}</span>
                            @if ($products->nextPageUrl())
                                <a href="{{ $products->nextPageUrl() }}" rel="next" class="bouton-secondaire">{{ __('Suivant') }} →</a>
                            @else <span></span> @endif
                        </nav>
                    @endif
                @else
                    <div class="mt-3 rounded-xl border border-dashed border-neutral-300 p-8 text-center">
                        <p class="font-semibold">{{ __('Aucun produit trouvé.') }}</p>
                        <a href="{{ route('search') }}" class="mt-2 inline-block text-vert underline">{{ __('Voir tous les produits') }}</a>
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-mise-en-page>
