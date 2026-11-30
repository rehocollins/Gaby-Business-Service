@props(['titre' => null, 'recherche' => ''])

@php $arbre = app(App\Domain\Catalog\CatalogReader::class)->categoryTree(); @endphp

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $titre ? $titre.' · ' : '' }}Gaby Business &amp; Services</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('scripts')
</head>
<body>
    <p class="bg-epice px-4 py-2 text-center text-xs font-semibold text-white">
        APERÇU : données d’essai et images fictives. Aucune commande n’est enregistrée ; ne saisissez pas de vraies informations personnelles.
    </p>

    <header class="sticky top-0 z-20 border-b border-neutral-200 bg-white">
        <div class="conteneur flex flex-wrap items-center gap-x-6 gap-y-3 py-3">
            <a href="{{ route('home') }}" class="shrink-0 leading-tight">
                <span class="block text-xl font-bold text-vert">Gaby<span class="text-or">.</span></span>
                <span class="block text-[10px] font-semibold uppercase tracking-wide text-neutral-600">Business &amp; Services</span>
            </a>

            <form action="{{ route('search') }}" role="search" class="order-last flex w-full rounded-full border-2 border-vert p-1 md:order-none md:w-auto md:flex-1">
                <label for="q" class="sr-only">Rechercher un produit</label>
                <input id="q" name="q" type="search" value="{{ $recherche }}" maxlength="80" placeholder="Rechercher un produit" class="min-w-0 flex-1 rounded-full px-4 text-sm outline-none">
                <button class="rounded-full bg-or px-5 py-2 text-sm font-bold text-vert-fonce">Rechercher</button>
            </form>

            <p class="hidden text-xs leading-tight lg:block">Livraison :<br><strong>Yaoundé</strong></p>

            <div class="ml-auto flex gap-2 text-xs font-semibold md:ml-0">
                <a href="{{ route('cart') }}" class="rounded-full bg-creme px-3 py-2 text-vert ring-1 ring-vert/30 hover:ring-vert">
                    Panier <span data-compteur-panier class="ml-1 inline-block min-w-5 rounded-full bg-or px-1 text-center text-vert-fonce" hidden>0</span>
                </a>
                <a href="{{ auth()->check() ? route('account') : route('login') }}" class="rounded-full bg-creme px-3 py-2 text-vert ring-1 ring-vert/30 hover:ring-vert">
                    {{ auth()->check() ? 'Mon compte' : 'Connexion' }}
                </a>
            </div>
        </div>

        <nav aria-label="Catégories" class="conteneur flex items-center gap-5 pb-2 text-sm">
            <details class="group relative shrink-0">
                <summary class="cursor-pointer list-none font-semibold">☰ Toutes les catégories</summary>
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
                @foreach ($arbre as $niveau1)
                    <li><a href="{{ route('category', $niveau1['slug']) }}" class="hover:underline">{{ $niveau1['name'] }}</a></li>
                @endforeach
            </ul>
        </nav>
    </header>

    <main>{{ $slot }}</main>

    <footer class="mt-16 bg-vert-fonce pb-24 pt-10 text-sm text-white lg:pb-10">
        <div class="conteneur grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <p class="font-bold">Gaby Business &amp; Services</p>
                <p class="mt-2 text-white/75">Vos achats, notre expertise.</p>
                <p class="text-white/75">Yaoundé, Cameroun</p>
            </div>
            <div>
                <p class="font-bold">Commandes et livraison</p>
                <p class="mt-2 text-white/75">Livraison à Yaoundé et retrait en boutique.</p>
            </div>
            <div>
                <p class="font-bold">Gros et achat à la demande</p>
                <p class="mt-2 text-white/75">Prix de gros à partir d’une quantité, par variante.</p>
            </div>
            <div>
                <p class="font-bold">Aide et conditions</p>
                <p class="mt-2 text-white/75">Conditions de vente, confidentialité et retours : à rédiger.</p>
            </div>
        </div>
    </footer>
</body>
</html>
