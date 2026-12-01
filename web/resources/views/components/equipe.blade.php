@props(['titre'])

@php
    use App\Domain\Staff\Ability;
    use App\Domain\Staff\Role;

    $role = Role::tryFrom((string) auth()->user()?->role);
    $liens = array_filter([
        // adresse, libellé, droit, pages qui allument ce lien
        ['staff.home', __('Accueil'), true, ['staff.home']],
        ['staff.orders', __('Commandes'), true, ['staff.orders', 'staff.order', 'staff.order.edit']],
        ['staff.returns', __('Retours'), $role !== Role::Courier, ['staff.returns']],
        ['staff.cash', __('Argent livreurs'), Ability::ValidateCash->allows($role), ['staff.cash']],
        ['staff.products', __('Produits'), Ability::ManageCatalog->allows($role), ['staff.product', 'staff.product.*', 'staff.products', 'staff.products.*']],
        ['staff.stock', __('Stock'), Ability::ViewStock->allows($role), ['staff.stock', 'staff.variant']],
        ['staff.categories', __('Catégories'), Ability::ManageCatalog->allows($role), ['staff.categories', 'staff.category']],
        ['staff.discounts', __('Codes'), Ability::ManageCatalog->allows($role), ['staff.discounts']],
        ['staff.reviews', __('Avis'), Ability::ManageCatalog->allows($role), ['staff.reviews']],
        ['staff.delivery', __('Livraison'), Ability::ManageDelivery->allows($role), ['staff.delivery']],
        ['staff.banners', __('Bannières'), Ability::ManagePages->allows($role), ['staff.banners']],
        ['staff.pages', __('Pages'), Ability::ManagePages->allows($role), ['staff.pages', 'staff.page']],
        ['staff.demand', __('Demande'), Ability::ManageCatalog->allows($role), ['staff.demand']],
        ['staff.settings', __('Réglages'), Ability::ManageSettings->allows($role), ['staff.settings']],
    ], fn (array $lien) => $lien[2]);
@endphp

<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $titre }} · {{ __('Équipe Gaby') }}</title>
    <x-icones/>
    @fonts
    @vite(['resources/css/app.css'])
    <x-dictionnaire/>
</head>
<body class="bg-neutral-50">
    @if (config('shop.online') !== true)
    <p class="bg-epice px-4 py-2 text-center text-xs font-semibold text-white">
        {{ __('APERÇU : administration en développement. Les données et les photos sont enregistrées sur cet ordinateur.') }}
    </p>
    @endif

    <header class="border-b border-neutral-200 bg-white">
        <div class="conteneur flex flex-wrap items-center justify-between gap-3 py-3">
            <p class="flex items-center gap-2 font-bold text-vert"><img src="/images/marque/icone-96.png" alt="" width="32" height="32" class="size-8"> Gaby · {{ __('Équipe') }}</p>
            <div class="flex items-center gap-3 text-sm">
                <x-langue/>
                <a href="{{ route('home') }}" class="underline">{{ __('Voir la boutique') }}</a>
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button class="underline">{{ __('Se déconnecter') }}</button>
                </form>
            </div>
        </div>
        {{-- Sur téléphone, une seule ligne qu'on fait défiler : les nombreux liens ne repoussent pas la page. --}}
        <nav aria-label="{{ __('Administration') }}" data-menu-equipe class="conteneur flex gap-2 overflow-x-auto pb-3 text-sm font-semibold md:flex-wrap md:overflow-visible">
            @foreach ($liens as [$route, $libelle, , $pages])
                @php $actif = request()->routeIs(...$pages); @endphp
                <a href="{{ route($route) }}" @if ($actif) aria-current="page" @endif
                   class="whitespace-nowrap rounded-full px-4 py-2 {{ $actif ? 'bg-vert text-white' : 'bg-creme text-vert' }}">{{ $libelle }}</a>
            @endforeach
        </nav>
        {{-- La page en cours reste visible dans le menu qui défile. --}}
        <script>
            const menu = document.querySelector('[data-menu-equipe]');
            const actif = menu.querySelector('[aria-current="page"]');
            if (actif) menu.scrollLeft = actif.offsetLeft - menu.offsetLeft - 16;
        </script>
    </header>

    <main class="conteneur py-6">
        <h1 class="text-2xl font-bold text-vert">{{ $titre }}</h1>

        @if (session('succes'))
            <p role="status" class="mt-3 rounded-xl border border-vert bg-white p-3 text-sm font-semibold text-vert">{{ session('succes') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" class="mt-3 rounded-xl border border-epice bg-white p-3 text-sm font-semibold text-epice">
                <p>{{ __('Rien n’a été enregistré :') }}</p>
                <ul class="mt-1 list-disc pl-5">
                    @foreach ($errors->all() as $erreur)
                        <li>{{ $erreur }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{ $slot }}
    </main>
</body>
</html>
