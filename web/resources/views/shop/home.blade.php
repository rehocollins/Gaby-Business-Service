<x-mise-en-page>
    <div class="conteneur">
        <section class="mt-4 overflow-hidden rounded-2xl bg-vert px-6 py-10 text-white md:px-12 md:py-14">
            <p class="text-sm font-semibold text-or">{{ __('Supermarché · Gros et détail · Gaby Spices') }}</p>
            <h1 class="mt-2 max-w-xl text-3xl font-bold leading-tight md:text-4xl">{{ __('Vos achats, notre expertise.') }}</h1>
            <p class="mt-3 max-w-lg text-white/85">{{ __('De bons produits, des prix compétitifs et un service sérieux,') }} {{ \App\Domain\Delivery\ManageDelivery::hasShipping() ? __('avec livraison à Yaoundé et expédition ailleurs au Cameroun.') : __('avec livraison à Yaoundé.') }}</p>
            <a href="{{ route('search') }}" class="bouton-principal mt-6">{{ __('Voir les produits') }}</a>
        </section>

        @if ($banners->isNotEmpty())
            <section class="mt-4" aria-label="{{ __('À la une') }}">
                <ul class="defile">
                    @foreach ($banners as $b)
                        <li class="w-full shrink-0 snap-start {{ $banners->count() > 1 ? 'md:w-2/3' : '' }}">
                            @if ($b->link)<a href="{{ $b->link }}" class="block">@endif
                                <figure class="relative overflow-hidden rounded-2xl">
                                    <img src="{{ $b->url }}" alt="{{ $b->alt }}" class="aspect-[2/1] w-full object-cover md:aspect-[4/1] md:max-h-64" @unless ($loop->first) loading="lazy" @endunless>
                                    @if ($b->title)<figcaption class="absolute inset-x-0 bottom-0 bg-black/55 px-4 py-2 font-bold text-white">{{ $b->title }}</figcaption>@endif
                                </figure>
                            @if ($b->link)</a>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="mt-10" aria-labelledby="rayons">
            <h2 id="rayons" class="text-xl font-bold">{{ __('Nos catégories') }}</h2>
            @php
                // Les catégories illustrées sortent en bannières ; les autres restent en petites cases.
                [$illustrees, $simples] = collect($categories)->partition(fn ($c) => $c['image'] !== null);
            @endphp
            @if ($illustrees->isNotEmpty())
                <ul class="mt-4 grid gap-3 {{ $illustrees->count() > 1 ? 'md:grid-cols-2' : '' }}">
                    @foreach ($illustrees as $categorie)
                        {{-- Une bannière seule sur sa ligne prend toute la largeur. --}}
                        <li class="{{ $illustrees->count() > 1 && $illustrees->count() % 2 === 1 && $loop->first ? 'md:col-span-2' : '' }}">
                            <a href="{{ route('category', $categorie['slug']) }}" class="block rounded-2xl hover:ring-4 hover:ring-or">
                                <x-banniere :image="$categorie['image']" class="aspect-[2/1] {{ $illustrees->count() % 2 === 1 && $loop->first ? 'md:aspect-[4/1]' : 'md:aspect-[5/2]' }}">
                                    <span class="block text-xl font-bold md:text-2xl">{{ $categorie['name'] }}</span>
                                    <span class="mt-1 block text-sm text-white/90">
                                        {{ $categorie['children'] ? implode(' · ', array_column($categorie['children'], 'name')) : __('Voir les produits') }}
                                    </span>
                                </x-banniere>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($simples->isNotEmpty())
                <ul class="mt-4 grid grid-cols-2 gap-3 md:grid-cols-4">
                    @foreach ($simples as $categorie)
                        <li>
                            <a href="{{ route('category', $categorie['slug']) }}" class="block h-full rounded-xl bg-creme p-4 hover:ring-2 hover:ring-or">
                                <span class="block font-semibold text-vert">{{ $categorie['name'] }}</span>
                                <span class="mt-1 block text-xs text-neutral-600">
                                    {{ $categorie['children'] ? implode(' · ', array_column($categorie['children'], 'name')) : __('Tous les produits') }}
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="mt-10" aria-labelledby="selection">
            <h2 id="selection" class="text-xl font-bold">{{ __('Notre sélection') }}</h2>
            <div class="defile mt-4">
                @foreach ($selection as $produit)
                    <x-carte-produit :produit="$produit" class="w-44 shrink-0 snap-start md:w-52"/>
                @endforeach
            </div>
        </section>

        <section class="mt-8" aria-labelledby="tous">
            <h2 id="tous" class="text-xl font-bold">{{ __('Tous les produits') }}</h2>
            <div class="grille-longue mt-4 grid grid-cols-2 gap-x-4 gap-y-8 md:grid-cols-3 lg:grid-cols-5">
                @foreach ($products as $produit)
                    <x-carte-produit :produit="$produit"/>
                @endforeach
            </div>
        </section>
    </div>
</x-mise-en-page>
