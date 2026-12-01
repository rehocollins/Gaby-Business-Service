@php
    use App\Support\Money;

    $optionNames = array_keys($product['options']);
    $couleurs = ['Noir' => '#171717', 'Beige' => '#d6c0a0'];
    $categorie = $path ? end($path) : null;
@endphp

<x-mise-en-page :titre="$product['name']">
    <div class="conteneur">
        @if (session('favori'))
            <p role="status" class="mt-3 rounded-xl bg-creme p-3 text-sm font-semibold text-vert">{{ session('favori') }} <a href="{{ route('favorites') }}" class="underline">Voir mes favoris</a></p>
        @endif
        <x-fil-ariane :chemin="$path" :dernier="$product['name']"/>

        <div class="grid gap-6 lg:grid-cols-12">
            {{-- Colonne gauche : galerie et vendeur --}}
            <div class="lg:col-span-5">
                <div class="flex flex-col-reverse gap-3 sm:flex-row" data-galerie>
                    @if ($product['images'])
                        @if (count($product['images']) > 1)
                            <ul class="flex gap-2 overflow-x-auto sm:block sm:w-20 sm:shrink-0 sm:space-y-3" aria-label="Autres photos">
                                @foreach ($product['images'] as $photo)
                                    <li class="w-16 shrink-0 sm:w-auto">
                                        {{-- Sans JavaScript, le lien ouvre la photo en grand. --}}
                                        <a href="{{ $photo['large'] }}" data-vignette @if ($loop->first) aria-current="true" @endif class="block overflow-hidden rounded-lg border border-neutral-200 aria-[current=true]:border-2 aria-[current=true]:border-vert">
                                            <img src="{{ $photo['thumb'] }}" alt="Photo {{ $loop->iteration }}" loading="lazy" class="block aspect-square w-full bg-neutral-100 object-contain">
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @else
                        <ul class="hidden w-20 shrink-0 space-y-3 sm:block" aria-label="Autres vues">
                            @foreach (['Vue 1', 'Vue 2', 'Vue 3'] as $vue)
                                <li class="overflow-hidden rounded-lg border {{ $loop->first ? 'border-2 border-vert' : 'border-neutral-200' }}">
                                    <x-visuel :tint="$product['tint']" :libelle="$vue" :decoratif="true"/>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="min-w-0 flex-1">
                        <div class="relative overflow-hidden rounded-2xl">
                            <x-visuel :tint="$product['tint']" :image="$product['images'][0]['large'] ?? null" :alt="$product['name']" :priorite="true" data-photo-principale/>
                            <x-coeur :produit="$product"/>
                            <button disabled title="Comparateur : bientôt disponible" class="absolute bottom-3 right-3 cursor-not-allowed rounded-full bg-neutral-800/80 px-4 py-2 text-xs font-semibold text-white">Comparer</button>
                        </div>
                        <p class="mt-3 text-center text-sm"><span class="rounded-lg bg-neutral-100 px-4 py-2 font-semibold">Photos</span></p>
                    </div>
                </div>

                <div class="mt-5 rounded-xl bg-creme p-4">
                    <p class="text-sm font-bold text-vert">Vendu par Gaby Business &amp; Services</p>
                    <p class="text-xs text-neutral-600">Yaoundé, Cameroun</p>
                </div>
            </div>

            {{-- Colonne centrale : informations --}}
            <div class="lg:col-span-4">
                <h1 class="text-xl font-bold leading-snug">{{ $product['name'] }}</h1>
                <p class="mt-1 text-sm text-neutral-600">Aucun avis pour l’instant</p>

                <div class="mt-4 border-y border-neutral-200 py-4">
                    <p class="text-3xl font-bold">{{ Money::fcfa($selected['price']) }}</p>
                    @if ($selected['wholesale'] !== null)
                        <p class="mt-1 text-sm font-semibold text-vert">Prix de gros : {{ Money::fcfa($selected['wholesale']) }} dès {{ $selected['min'] }} unités</p>
                    @else
                        <p class="mt-1 text-sm text-neutral-600">Pas de prix de gros pour cette variante</p>
                    @endif
                </div>

                @foreach ($optionNames as $i => $name)
                    <div class="mt-4">
                        <p class="text-sm"><strong>{{ $name }} :</strong> {{ $selected['values'][$i] }}</p>
                        <ul class="mt-2 flex flex-wrap gap-2">
                            @foreach ($product['options'][$name] as $value)
                                @php
                                    $wanted = $selected['values'];
                                    $wanted[$i] = $value;
                                    $target = collect($product['variants'])->firstWhere('values', $wanted);
                                    $active = $selected['values'][$i] === $value;
                                    $soldOut = ! $target || $target['stock'] === 0;
                                @endphp
                                <li>
                                    <a href="{{ route('product', ['slug' => $product['slug'], 'v' => $target['id'] ?? $selected['id']]) }}"
                                       @if ($active) aria-current="true" @endif
                                       class="pastille {{ $active ? 'border-2 border-vert font-semibold' : 'hover:border-vert' }} {{ $soldOut ? 'text-neutral-600 line-through' : '' }}">
                                        @if ($name === 'Couleur' && isset($couleurs[$value]))
                                            <span class="mr-1 inline-block size-3 rounded-full align-middle" style="background: {{ $couleurs[$value] }}"></span>
                                        @endif
                                        {{ $value }}@if ($soldOut)<span class="sr-only"> (épuisé)</span>@endif
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach

                <p class="mt-4 text-sm {{ $selected['stock'] > 0 ? 'text-vert' : 'font-semibold text-epice' }}">
                    {{ $selected['stock'] > 0 ? $selected['stock'].' disponible(s)' : 'Rupture de stock pour ce choix' }}
                </p>

                <button type="button" data-ouvrir-quantites class="bouton-secondaire mt-3 w-full">Choisir les options et la quantité</button>

                <div class="mt-4 rounded-xl border border-dashed border-or p-3 text-sm">
                    <strong>Achat à la demande :</strong> vous cherchez une autre marchandise ou une grande quantité ? Le contact WhatsApp sera ajouté ici.
                </div>

                @if ($product['highlights'])
                    <h2 class="mt-6 font-bold">Caractéristiques clés</h2>
                    <dl class="mt-2 grid grid-cols-2 gap-4 rounded-xl bg-neutral-50 p-4 sm:grid-cols-3">
                        @foreach ($product['highlights'] as $label => $value)
                            <div>
                                <dt class="text-xs text-neutral-600">{{ $label }}</dt>
                                <dd class="mt-1 text-sm font-bold">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </div>

            {{-- Colonne droite : panneau d'achat --}}
            <aside class="lg:col-span-3">
                <div class="space-y-4 rounded-2xl border border-neutral-200 p-4 text-sm shadow-sm lg:sticky lg:top-36">
                    <div>
                        <h2 class="font-bold">Livraison</h2>
                        <p class="mt-1 text-neutral-700">À Yaoundé, tarif selon la zone. @if (\App\Domain\Delivery\ManageDelivery::hasShipping())Expédition dans les autres villes, payée d’avance. @endif Retrait en boutique si disponible.</p>
                    </div>
                    <div class="border-t border-neutral-200 pt-4">
                        <h2 class="font-bold">Paiement</h2>
                        <p class="mt-1 text-neutral-700">À la réception ou d’avance après confirmation. Moyens à confirmer. Aucun paiement n’est effectué sur ce site.</p>
                    </div>
                    <div class="border-t border-neutral-200 pt-4">
                        <h2 class="font-bold">Retours et remboursement</h2>
                        <p class="mt-1 text-neutral-700">Conditions à définir.</p>
                    </div>
                    <div class="hidden gap-2 lg:grid">
                        <button type="button" data-ajouter data-produit="{{ $product['slug'] }}" data-variante="{{ $selected['id'] }}" data-stock="{{ $selected['stock'] }}" @disabled($selected['stock'] === 0) class="bouton-principal">Ajouter au panier</button>
                        <button disabled class="bouton-secondaire">Discuter sur WhatsApp</button>
                        <p class="text-center text-xs text-neutral-500">WhatsApp : bientôt disponible</p>
                    </div>
                </div>
            </aside>
        </div>

        @if ($sameCategory)
            <section class="mt-12">
                <h2 class="text-lg font-bold">Dans la même catégorie{{ $categorie ? ' : '.$categorie['name'] : '' }}</h2>
                <div class="defile mt-4">
                    @foreach ($sameCategory as $autre)
                        <x-carte-produit :produit="$autre" class="w-44 shrink-0 snap-start"/>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="mt-12" data-onglets>
            {{-- Un onglet sans contenu n'est pas affiché. --}}
            @php
                $onglets = array_filter([
                    'caracteristiques' => $product['attributes'] ? 'Caractéristiques' : null,
                    'avis' => 'Avis',
                    'vendeur' => 'Vendeur',
                    'description' => $product['description'] !== '' ? 'Description' : null,
                ]);
            @endphp
            <div class="flex gap-6 overflow-x-auto border-b border-neutral-200" role="tablist">
                @foreach ($onglets as $key => $label)
                    <button type="button" role="tab" id="onglet-{{ $key }}" aria-controls="panneau-{{ $key }}" data-onglet="{{ $key }}" class="border-b-4 border-transparent py-3 text-sm whitespace-nowrap">{{ $label }}</button>
                @endforeach
            </div>
            @if (isset($onglets['caracteristiques']))
                <div data-panneau="caracteristiques" role="tabpanel" id="panneau-caracteristiques" aria-labelledby="onglet-caracteristiques" class="pt-4">
                    <dl class="grid border-l border-t border-neutral-200 text-sm md:grid-cols-2">
                        @foreach ($product['attributes'] as $label => $value)
                            <div class="grid grid-cols-2 border-b border-r border-neutral-200">
                                <dt class="bg-neutral-50 p-3 text-neutral-600">{{ $label }}</dt>
                                <dd class="p-3 font-semibold">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            @endif
            <div data-panneau="avis" role="tabpanel" id="panneau-avis" aria-labelledby="onglet-avis" class="pt-4 text-sm"><p>Aucun avis pour l’instant. Seuls les clients ayant reçu le produit pourront en donner, après modération.</p></div>
            <div data-panneau="vendeur" role="tabpanel" id="panneau-vendeur" aria-labelledby="onglet-vendeur" class="pt-4 text-sm"><p>Gaby Business &amp; Services, à Yaoundé. Livraison dans la ville et retrait en boutique.</p></div>
            @if (isset($onglets['description']))
                <div data-panneau="description" role="tabpanel" id="panneau-description" aria-labelledby="onglet-description" class="pt-4 text-sm"><p>{{ $product['description'] }}</p></div>
            @endif
        </section>

        @if ($selection)
            <section class="mt-12">
                <h2 class="text-lg font-bold">Notre sélection</h2>
                <div class="defile mt-4">
                    @foreach ($selection as $autre)
                        <x-carte-produit :produit="$autre" class="w-44 shrink-0 snap-start"/>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($product['keywords'])
            <section class="mt-8">
                <h2 class="text-lg font-bold">Recherches similaires</h2>
                <ul class="mt-3 flex flex-wrap gap-2">
                    @foreach ($product['keywords'] as $mot)
                        <li><a href="{{ route('search', ['q' => $mot]) }}" class="inline-block rounded-full border border-neutral-300 px-4 py-2 text-sm hover:border-vert">{{ $mot }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    {{-- Barre fixe sur téléphone --}}
    <div class="fixed inset-x-0 bottom-0 z-10 grid grid-cols-2 gap-3 border-t border-neutral-200 bg-white p-3 lg:hidden">
        <button disabled class="bouton-secondaire">WhatsApp (bientôt)</button>
        <button type="button" data-ajouter data-produit="{{ $product['slug'] }}" data-variante="{{ $selected['id'] }}" data-stock="{{ $selected['stock'] }}" @disabled($selected['stock'] === 0) class="bouton-principal">Ajouter au panier</button>
    </div>

    <div data-annonce role="status" class="fixed inset-x-4 bottom-24 z-30 mx-auto max-w-md rounded-xl bg-vert-fonce p-4 text-sm text-white shadow-xl lg:bottom-6" hidden>
        <span data-annonce-texte></span> <a href="{{ route('cart') }}" class="ml-2 font-bold text-or underline">Voir le panier</a>
    </div>

    <dialog data-quantites data-produit="{{ $product['slug'] }}" aria-label="Options et quantités" class="m-0 ml-auto h-full max-h-full w-full max-w-md p-0 backdrop:bg-black/40">
        <div class="flex h-full flex-col">
            <div class="flex items-start justify-between gap-4 border-b border-neutral-200 p-4">
                <h2 class="font-bold">Options et quantités</h2>
                <form method="dialog"><button class="rounded-full bg-neutral-100 px-3 py-1 text-sm">Fermer</button></form>
            </div>
            <ul class="flex-1 space-y-3 overflow-y-auto p-4">
                @foreach ($product['variants'] as $variante)
                    <li data-ligne data-variante="{{ $variante['id'] }}" data-prix="{{ $variante['price'] }}" data-gros="{{ $variante['wholesale'] }}" data-seuil="{{ $variante['min'] }}" data-stock="{{ $variante['stock'] }}" class="rounded-xl border border-neutral-200 p-3">
                        <label class="flex items-center justify-between gap-3">
                            <span>
                                <span class="block text-sm font-semibold">{{ $variante['label'] }}</span>
                                <span class="block text-xs text-neutral-600">{{ Money::fcfa($variante['price']) }} · {{ $variante['stock'] > 0 ? $variante['stock'].' en stock' : 'épuisé' }}</span>
                                @if ($variante['wholesale'] !== null)
                                    <span class="block text-xs text-vert">Gros dès {{ $variante['min'] }} : {{ Money::fcfa($variante['wholesale']) }}</span>
                                @endif
                            </span>
                            <input type="number" min="0" max="{{ $variante['stock'] }}" step="1" value="0" inputmode="numeric" @disabled($variante['stock'] === 0) class="w-20 rounded-lg border border-neutral-300 p-2 text-right disabled:bg-neutral-100">
                        </label>
                        <p data-resultat aria-live="polite" class="mt-1 text-xs font-semibold"></p>
                    </li>
                @endforeach
            </ul>
            <div class="border-t border-neutral-200 p-4">
                <p class="flex justify-between text-sm"><span><span data-articles>0</span> article(s)</span> <strong data-total>0 FCFA</strong></p>
                <p class="mt-1 text-xs text-neutral-500">Estimation. Le prix de gros se calcule séparément pour chaque variante.</p>
                <button type="button" data-ajouter-selection disabled class="bouton-principal mt-3 w-full">Ajouter au panier</button>
            </div>
        </div>
    </dialog>
</x-mise-en-page>
