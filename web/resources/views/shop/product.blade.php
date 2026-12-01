@php
    use App\Support\Money;

    $optionNames = array_keys($product['options']);
    $couleurs = ['Noir' => '#171717', 'Beige' => '#d6c0a0'];
    $categorie = $path ? end($path) : null;
    $numero = \App\Domain\Settings\ShopWhatsapp::current();
    $ecrire = fn (string $message) => $numero === null ? null : \App\Domain\Orders\OrderMessage::whatsappLink($numero, $message);
    $question = $ecrire(__('Bonjour, j’ai une question sur le produit « :nom ».', ['nom' => $product['name']]));
    $pages = \App\Domain\Pages\Pages::visible();
    $pageRetours = isset($pages['retours']) ? 'retours' : (isset($pages['conditions-de-vente']) ? 'conditions-de-vente' : null);
@endphp

<x-mise-en-page :titre="$product['name']">
    <div class="conteneur">
        @if (session('favori'))
            <p role="status" class="mt-3 rounded-xl bg-creme p-3 text-sm font-semibold text-vert">{{ session('favori') }} <a href="{{ route('favorites') }}" class="underline">{{ __('Voir mes favoris') }}</a></p>
        @endif
        <x-fil-ariane :chemin="$path" :dernier="$product['name']"/>

        <div class="grid gap-6 lg:grid-cols-12">
            {{-- Colonne gauche : galerie et vendeur --}}
            <div class="lg:col-span-5">
                @if ($product['video'])
                    <figure class="mb-4">
                        {{-- Rien n’est chargé avant que le client appuie sur lecture. --}}
                        <video controls preload="none" playsinline poster="{{ $product['video']['poster'] }}" class="aspect-video w-full rounded-xl bg-black" aria-label="{{ __('Vidéo de :nom', ['nom' => $product['name']]) }}">
                            <source src="{{ route('product.video', $product['slug'], false) }}" type="video/mp4">
                        </video>
                        <figcaption class="mt-1 text-xs text-neutral-600">{{ __('Vidéo (:n Mo) : elle ne se charge que si vous appuyez sur lecture.', ['n' => number_format($product['video']['size'] / 1048576, 1, ',', ' ')]) }}</figcaption>
                    </figure>
                @endif
                <div class="flex flex-col-reverse gap-3 sm:flex-row" data-galerie>
                    @if ($product['images'])
                        @if (count($product['images']) > 1)
                            <ul class="flex gap-2 overflow-x-auto sm:block sm:w-20 sm:shrink-0 sm:space-y-3" aria-label="{{ __('Autres photos') }}">
                                @foreach ($product['images'] as $photo)
                                    <li class="w-16 shrink-0 sm:w-auto">
                                        {{-- Sans JavaScript, le lien ouvre la photo en grand. --}}
                                        <a href="{{ $photo['large'] }}" data-vignette @if ($loop->first) aria-current="true" @endif class="block overflow-hidden rounded-lg border border-neutral-200 aria-[current=true]:border-2 aria-[current=true]:border-vert">
                                            <img src="{{ $photo['thumb'] }}" alt="{{ __('Photo') }} {{ $loop->iteration }}" loading="lazy" class="block aspect-square w-full bg-neutral-100 object-contain">
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @else
                        <ul class="hidden w-20 shrink-0 space-y-3 sm:block" aria-label="{{ __('Autres vues') }}">
                            @foreach ([__('Vue 1'), __('Vue 2'), __('Vue 3')] as $vue)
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
                        </div>
                        <p class="mt-3 text-center text-sm"><span class="rounded-lg bg-neutral-100 px-4 py-2 font-semibold">{{ __('Photos') }}</span></p>
                    </div>
                </div>

                <div class="mt-5 rounded-xl bg-creme p-4">
                    <p class="text-sm font-bold text-vert">{{ __('Vendu par Gaby Business & Services') }}</p>
                    <p class="text-xs text-neutral-600">Yaoundé, Cameroun</p>
                </div>
            </div>

            {{-- Colonne centrale : informations --}}
            <div class="lg:col-span-4">
                <h1 class="text-xl font-bold leading-snug">{{ $product['name'] }}</h1>
                <p class="mt-1 text-sm text-neutral-600">{{ __('Aucun avis pour l’instant') }}</p>

                <div class="mt-4 border-y border-neutral-200 py-4">
                    <p class="text-3xl font-bold">{{ Money::fcfa($selected['price']) }}</p>
                    @if ($selected['wholesale'] !== null)
                        <p class="mt-1 text-sm font-semibold text-vert">{{ __('Prix de gros : :prix dès :n unités', ['prix' => Money::fcfa($selected['wholesale']), 'n' => $selected['min']]) }}</p>
                    @else
                        <p class="mt-1 text-sm text-neutral-600">{{ __('Pas de prix de gros pour cette variante') }}</p>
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
                                        {{ $value }}@if ($soldOut)<span class="sr-only"> {{ __('(épuisé)') }}</span>@endif
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach

                <p class="mt-4 text-sm {{ $selected['stock'] > 0 ? 'text-vert' : 'font-semibold text-epice' }}">
                    {{ $selected['stock'] > 0 ? __(':n disponible(s)', ['n' => $selected['stock']]) : __('Rupture de stock pour ce choix') }}
                </p>

                <button type="button" data-ouvrir-quantites class="bouton-secondaire mt-3 w-full">{{ __('Choisir les options et la quantité') }}</button>

                @if ($numero !== null)
                    <div class="mt-4 rounded-xl border border-dashed border-or p-3 text-sm">
                        <strong>{{ __('Achat à la demande :') }}</strong> {{ __('vous cherchez une autre marchandise ou une grande quantité ?') }}
                        <a href="{{ $ecrire(__('Bonjour, je cherche une marchandise ou une grande quantité : ')) }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-vert underline">{{ __('Écrivez-nous sur WhatsApp') }}</a>.
                    </div>
                @endif

                @if ($product['highlights'])
                    <h2 class="mt-6 font-bold">{{ __('Caractéristiques clés') }}</h2>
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
                        <h2 class="font-bold">{{ __('Livraison') }}</h2>
                        <p class="mt-1 text-neutral-700">{{ __('À Yaoundé, tarif selon la zone.') }} @if (\App\Domain\Delivery\ManageDelivery::hasShipping()){{ __('Expédition dans les autres villes, payée d’avance.') }} @endif {{ __('Retrait en boutique si disponible.') }}</p>
                    </div>
                    <div class="border-t border-neutral-200 pt-4">
                        <h2 class="font-bold">{{ __('Paiement') }}</h2>
                        <p class="mt-1 text-neutral-700">{{ __('À la réception ou d’avance après confirmation.') }} {{ \App\Domain\Settings\PaymentMethods::sentence() }} {{ __('Aucun paiement n’est effectué sur ce site.') }}</p>
                    </div>
                    <div class="border-t border-neutral-200 pt-4">
                        <h2 class="font-bold">{{ __('Retours et remboursement') }}</h2>
                        <p class="mt-1 text-neutral-700">@if ($pageRetours)<a href="{{ route('page', $pageRetours) }}" class="underline">{{ __('Lire nos conditions') }}</a>@else {{ __('Contactez la boutique avant tout retour.') }}@endif</p>
                    </div>
                    <div class="hidden gap-2 lg:grid">
                        <button type="button" data-ajouter data-produit="{{ $product['slug'] }}" data-variante="{{ $selected['id'] }}" data-stock="{{ $selected['stock'] }}" @disabled($selected['stock'] === 0) class="bouton-principal">{{ __('Ajouter au panier') }}</button>
                        @if ($question)<a href="{{ $question }}" target="_blank" rel="noopener noreferrer" class="bouton-secondaire">{{ __('Discuter sur WhatsApp') }}</a>@endif
                    </div>
                    <button type="button" data-comparer="{{ $product['slug'] }}" aria-pressed="false" class="bouton-secondaire w-full">{{ __('Comparer') }}</button>
                </div>
            </aside>
        </div>

        @if ($sameCategory)
            <section class="mt-12">
                <h2 class="text-lg font-bold">{{ __('Dans la même catégorie') }}{{ $categorie ? ' : '.$categorie['name'] : '' }}</h2>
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
                    'caracteristiques' => $product['attributes'] ? __('Caractéristiques') : null,
                    'avis' => __('Avis'),
                    'vendeur' => __('Vendeur'),
                    'description' => $product['description'] !== '' ? __('Description') : null,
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
            <div data-panneau="avis" role="tabpanel" id="panneau-avis" aria-labelledby="onglet-avis" class="pt-4 text-sm">
                @if ($reviews['count'] === 0)
                    <p>{{ __('Aucun avis pour l’instant. Seuls les clients ayant reçu le produit pourront en donner, après modération.') }}</p>
                @else
                    <p class="font-bold">{{ __('Note moyenne : :note sur 5 (:n avis)', ['note' => number_format($reviews['average'], 1, ',', ''), 'n' => $reviews['count']]) }}</p>
                    <ul class="mt-3 space-y-3">
                        @foreach ($reviews['list'] as $avis)
                            <li class="rounded-xl border border-neutral-200 p-3">
                                <p><span aria-label="{{ __('Note :n sur 5', ['n' => $avis->rating]) }}" class="text-or">{{ str_repeat('★', $avis->rating).str_repeat('☆', 5 - $avis->rating) }}</span> <strong>{{ $avis->author }}</strong> · {{ \Illuminate\Support\Carbon::parse($avis->updated_at, 'UTC')->timezone('Africa/Douala')->format('d/m/Y') }}</p>
                                <p class="text-xs font-semibold text-vert">{{ __('Achat vérifié') }}</p>
                                @if ($avis->comment)<p class="mt-1 whitespace-pre-line break-words">{{ $avis->comment }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                <p class="mt-3 text-xs text-neutral-600">{{ __('Vous avez reçu ce produit ? Donnez votre avis depuis le détail de votre commande, dans « Mon compte ».') }}</p>
            </div>
            <div data-panneau="vendeur" role="tabpanel" id="panneau-vendeur" aria-labelledby="onglet-vendeur" class="pt-4 text-sm"><p>{{ __('Gaby Business & Services, à Yaoundé. Livraison dans la ville et retrait en boutique.') }}</p></div>
            @if (isset($onglets['description']))
                <div data-panneau="description" role="tabpanel" id="panneau-description" aria-labelledby="onglet-description" class="pt-4 text-sm"><p>{{ $product['description'] }}</p></div>
            @endif
        </section>

        @if ($selection)
            <section class="mt-12">
                <h2 class="text-lg font-bold">{{ __('Notre sélection') }}</h2>
                <div class="defile mt-4">
                    @foreach ($selection as $autre)
                        <x-carte-produit :produit="$autre" class="w-44 shrink-0 snap-start"/>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($product['keywords'])
            <section class="mt-8">
                <h2 class="text-lg font-bold">{{ __('Recherches similaires') }}</h2>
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
        @if ($question)<a href="{{ $question }}" target="_blank" rel="noopener noreferrer" class="bouton-secondaire">WhatsApp</a>@endif
        <button type="button" data-ajouter data-produit="{{ $product['slug'] }}" data-variante="{{ $selected['id'] }}" data-stock="{{ $selected['stock'] }}" @disabled($selected['stock'] === 0) class="bouton-principal">{{ __('Ajouter au panier') }}</button>
    </div>

    <div data-annonce role="status" class="fixed inset-x-4 bottom-24 z-30 mx-auto max-w-md rounded-xl bg-vert-fonce p-4 text-sm text-white shadow-xl lg:bottom-6" hidden>
        <span data-annonce-texte></span> <a href="{{ route('cart') }}" class="ml-2 font-bold text-or underline">{{ __('Voir le panier') }}</a>
    </div>

    <dialog data-quantites data-produit="{{ $product['slug'] }}" aria-label="{{ __('Options et quantités') }}" class="m-0 ml-auto h-full max-h-full w-full max-w-md p-0 backdrop:bg-black/40">
        <div class="flex h-full flex-col">
            <div class="flex items-start justify-between gap-4 border-b border-neutral-200 p-4">
                <h2 class="font-bold">{{ __('Options et quantités') }}</h2>
                <form method="dialog"><button class="rounded-full bg-neutral-100 px-3 py-1 text-sm">{{ __('Fermer') }}</button></form>
            </div>
            <ul class="flex-1 space-y-3 overflow-y-auto p-4">
                @foreach ($product['variants'] as $variante)
                    <li data-ligne data-variante="{{ $variante['id'] }}" data-prix="{{ $variante['price'] }}" data-gros="{{ $variante['wholesale'] }}" data-seuil="{{ $variante['min'] }}" data-stock="{{ $variante['stock'] }}" class="rounded-xl border border-neutral-200 p-3">
                        <label class="flex items-center justify-between gap-3">
                            <span>
                                <span class="block text-sm font-semibold">{{ $variante['label'] }}</span>
                                <span class="block text-xs text-neutral-600">{{ Money::fcfa($variante['price']) }} · {{ $variante['stock'] > 0 ? __(':n en stock', ['n' => $variante['stock']]) : __('épuisé') }}</span>
                                @if ($variante['wholesale'] !== null)
                                    <span class="block text-xs text-vert">{{ __('Gros dès :n : :prix', ['n' => $variante['min'], 'prix' => Money::fcfa($variante['wholesale'])]) }}</span>
                                @endif
                            </span>
                            <input type="number" min="0" max="{{ $variante['stock'] }}" step="1" value="0" inputmode="numeric" @disabled($variante['stock'] === 0) class="w-20 rounded-lg border border-neutral-300 p-2 text-right disabled:bg-neutral-100">
                        </label>
                        <p data-resultat aria-live="polite" class="mt-1 text-xs font-semibold"></p>
                    </li>
                @endforeach
            </ul>
            <div class="border-t border-neutral-200 p-4">
                <p class="flex justify-between text-sm"><span><span data-articles>0</span> {{ __('article(s)') }}</span> <strong data-total>0 FCFA</strong></p>
                <p class="mt-1 text-xs text-neutral-500">{{ __('Estimation. Le prix de gros se calcule séparément pour chaque variante.') }}</p>
                <button type="button" data-ajouter-selection disabled class="bouton-principal mt-3 w-full">{{ __('Ajouter au panier') }}</button>
            </div>
        </div>
    </dialog>
</x-mise-en-page>
