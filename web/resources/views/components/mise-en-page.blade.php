@props(['titre' => null, 'recherche' => ''])

@php $arbre = app(App\Domain\Catalog\CatalogReader::class)->categoryTree(); @endphp

<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $titre ? $titre.' · ' : '' }}Gaby Business &amp; Services</title>
    <x-icones/>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-dictionnaire/>
    @if (auth()->check() && session(\App\Http\AccountSession::PROVIDER) === \App\Domain\Auth\Identity::GOOGLE)
        <meta name="panier-compte" content="{{ route('account.cart', [], false) }}" data-fusion="{{ session(\App\Http\Controllers\CustomerAccountController::CART_MERGED) ? '0' : '1' }}">
    @endif
    @stack('scripts')
</head>
<body>
    <a href="#contenu" class="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-40 focus:rounded-full focus:bg-or focus:px-4 focus:py-2 focus:text-sm focus:font-bold focus:text-vert-fonce">{{ __('Aller au contenu') }}</a>
    @php $annonce = \App\Domain\Settings\Announcement::current(); @endphp
    @if ($annonce)
        {{-- La bande rouge porte l'annonce du propriétaire : texte simple, toujours échappé. --}}
        <aside aria-label="{{ __('Annonce de la boutique') }}" class="bg-epice px-4 py-2 text-center text-sm font-bold text-white print:hidden">
            <p lang="{{ $annonce['lang'] }}" class="break-words">{{ $annonce['text'] }}</p>
        </aside>
    @endif
    @if (config('shop.online') !== true)
    {{-- Avec une annonce, l'avertissement d'aperçu passe sur une bande discrète, sans disparaître. --}}
    <p class="{{ $annonce ? 'bg-neutral-100 text-neutral-700' : 'bg-epice text-white' }} px-4 py-2 text-center text-xs font-semibold print:hidden">
        {{ __('APERÇU : boutique en préparation. Les commandes passées ici sont des essais. La connexion, les favoris et les commandes sont enregistrés sur cet ordinateur ; la connexion passe aussi par Firebase.') }}
    </p>
    @endif

    <header class="z-20 md:sticky md:top-0 border-b border-neutral-200 bg-white print:hidden">
        <div class="conteneur flex flex-wrap items-center gap-x-3 gap-y-3 py-3 md:gap-x-6">
            <a href="{{ route('home') }}" class="flex shrink-0 items-center gap-2 leading-tight">
                <img src="/images/marque/icone-96.png" alt="" width="40" height="40" class="size-10">
                <span class="sr-only sm:not-sr-only">
                    <span class="block text-xl font-bold uppercase tracking-wider text-vert">Gaby</span>
                    <span class="block text-[8px] font-semibold uppercase text-vert md:text-[10px] md:tracking-wide">Business &amp; Services</span>
                </span>
            </a>

            <form action="{{ route('search') }}" role="search" class="order-last flex w-full rounded-full border-2 border-vert p-1 md:order-none md:w-auto md:flex-1">
                <label for="q" class="sr-only">{{ __('Rechercher un produit') }}</label>
                <input id="q" name="q" type="search" value="{{ $recherche }}" maxlength="80" placeholder="{{ __('Rechercher un produit') }}" enterkeyhint="search" class="min-w-0 flex-1 rounded-full px-4 text-sm outline-none">
                <button class="rounded-full bg-or px-5 py-2 text-sm font-bold text-vert-fonce">{{ __('Rechercher') }}</button>
            </form>

            <p class="hidden text-xs leading-tight lg:block">{{ __('Livraison :') }}<br><strong>Yaoundé</strong></p>

            <x-langue/>

            <div class="ml-auto flex gap-1 text-xs font-semibold md:ml-0 md:gap-2">
                <a href="{{ route('cart') }}" class="self-center rounded-full bg-creme px-2 py-2 text-vert ring-1 ring-vert/30 hover:ring-vert md:px-3">
                    {{ __('Panier') }} <span data-compteur-panier class="ml-1 inline-block min-w-5 rounded-full bg-or px-1 text-center text-vert-fonce" hidden>0</span>
                </a>
                @if (session(App\Http\AccountSession::PROVIDER) !== App\Domain\Auth\Identity::PASSWORD)
                    <a href="{{ route('favorites') }}" title="{{ __('Mes favoris') }}" class="grid size-9 place-items-center self-center rounded-full bg-creme text-lg leading-none text-vert ring-1 ring-vert/30 hover:ring-vert">
                        <span aria-hidden="true">♡</span><span class="sr-only">{{ __('Mes favoris') }}</span>
                    </a>
                @endif
                @auth
                    @php
                        // Le personnel connecté par e-mail revient à son espace ; les autres à « Mon compte ».
                        $equipe = session(App\Http\AccountSession::PROVIDER) === App\Domain\Auth\Identity::PASSWORD;
                    @endphp
                    <a href="{{ route($equipe ? 'staff.home' : 'account') }}" data-icone-compte
                       title="{{ $equipe ? __('Espace équipe') : __('Mon compte') }} : {{ auth()->user()->name }}"
                       class="grid size-9 place-items-center self-center rounded-full bg-vert text-sm font-bold uppercase text-white ring-2 ring-or hover:bg-vert-fonce">
                        <span aria-hidden="true">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
                        <span class="sr-only">{{ $equipe ? __('Espace équipe') : __('Mon compte') }}</span>
                    </a>
                @else
                    <a href="{{ route('login') }}" class="self-center rounded-full bg-creme px-2 py-2 text-vert ring-1 ring-vert/30 hover:ring-vert md:px-3">{{ __('Connexion') }}</a>
                @endauth
            </div>
        </div>

        <nav aria-label="{{ __('Catégories et aide') }}" class="conteneur flex items-center gap-5 pb-2 text-sm">
            <details data-menu-categories class="group relative shrink-0">
                <summary class="cursor-pointer list-none font-semibold"><span aria-hidden="true">☰</span> {{ __('Toutes les catégories') }}</summary>
                <div class="absolute left-0 top-8 z-30 max-h-[60vh] w-72 overflow-y-auto rounded-xl border border-neutral-200 bg-white p-4 shadow-xl">
                    <ul class="space-y-3">
                        @foreach ($arbre as $niveau1)
                            <li>
                                <a href="{{ route('category', $niveau1['slug']) }}" class="font-semibold hover:underline">{{ $niveau1['name'] }}</a>
                                @if ($niveau1['children'])
                                    <ul class="ml-3 mt-1 space-y-1 border-l border-neutral-200 pl-3">
                                        @foreach ($niveau1['children'] as $niveau2)
                                            <li>
                                                <a href="{{ route('category', $niveau2['slug']) }}" class="hover:underline">{{ $niveau2['name'] }}</a>
                                                @foreach ($niveau2['children'] as $niveau3)
                                                    <a href="{{ route('category', $niveau3['slug']) }}" class="ml-3 block text-neutral-600 hover:underline">{{ $niveau3['name'] }}</a>
                                                @endforeach
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </details>
            <ul class="flex gap-5 overflow-x-auto whitespace-nowrap text-neutral-700">
                <li><a href="{{ route('guide') }}" class="font-semibold text-vert underline">{{ __('Comment acheter') }}</a></li>
                @foreach ($arbre as $niveau1)
                    <li><a href="{{ route('category', $niveau1['slug']) }}" class="hover:underline">{{ $niveau1['name'] }}</a></li>
                @endforeach
            </ul>
        </nav>
    </header>

    <main id="contenu" tabindex="-1" class="outline-none">{{ $slot }}</main>

    <div data-barre-comparaison hidden class="sticky bottom-0 z-20 border-t-2 border-or bg-white p-3 shadow-lg print:hidden">
        <div class="conteneur flex flex-wrap items-center justify-between gap-2 text-sm">
            <span class="font-semibold">{{ __('Comparaison :') }} <span data-nombre-comparaison>0</span> / 4</span>
            <span class="flex gap-3"><button type="button" data-vider-comparaison class="underline">{{ __('Vider') }}</button> <a data-lien-comparer href="{{ route('compare') }}" class="bouton-principal" hidden>{{ __('Comparer') }}</a></span>
        </div>
    </div>

    <div data-installation hidden class="conteneur mt-10 rounded-2xl bg-creme p-4 text-sm print:hidden">
        <p class="font-bold text-vert">{{ __('Gardez la boutique sur votre téléphone') }}</p>
        <button type="button" data-installer hidden class="bouton-principal mt-2">{{ __('Installer l’application') }}</button>
        <p data-aide-iphone hidden class="mt-1">{{ __('Sur iPhone : touchez « Partager », puis « Sur l’écran d’accueil ».') }}</p>
    </div>

    <footer class="mt-16 bg-vert-fonce pb-24 pt-10 text-sm text-white lg:pb-10 print:hidden">
        <div class="conteneur grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <img src="/images/marque/icone-192.png" alt="" width="56" height="56" loading="lazy" class="mb-3 size-14">
                <p class="font-bold">Gaby Business &amp; Services</p>
                <p class="mt-2 text-white/75">{{ __('Vos achats, notre expertise.') }}</p>
                <p class="text-white/75">Yaoundé, Cameroun</p>
            </div>
            <div>
                <p class="font-bold">{{ __('Commandes et livraison') }}</p>
                <p class="mt-2 text-white/75">{{ \App\Domain\Delivery\ManageDelivery::hasShipping() ? __('Livraison à Yaoundé, expédition ailleurs au Cameroun et retrait en boutique.') : __('Livraison à Yaoundé et retrait en boutique.') }}</p>
                <p class="mt-2"><a href="{{ route('guide') }}" class="font-semibold underline">{{ __('Comment acheter (vidéo et guide PDF)') }}</a></p>
            </div>
            <div>
                <p class="font-bold">{{ __('Gros et achat à la demande') }}</p>
                <p class="mt-2 text-white/75">{{ __('Prix de gros à partir d’une quantité, par variante.') }}</p>
            </div>
            <div>
                <p class="font-bold">{{ __('Aide et conditions') }}</p>
                <ul class="mt-2 space-y-1">
                    @forelse (\App\Domain\Pages\Pages::visible() as $adresse => $titrePage)
                        <li><a href="{{ route('page', $adresse) }}" class="underline">{{ __($titrePage) }}</a></li>
                    @empty
                        <li class="text-white/75">{{ __('Pour toute question, contactez la boutique.') }}</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </footer>
</body>
</html>
