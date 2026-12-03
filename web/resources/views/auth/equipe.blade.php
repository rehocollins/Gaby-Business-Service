@php
    use App\Domain\Staff\Ability;
    use App\Domain\Staff\Role;

    $role = Role::tryFrom($user->role);
    $plusGrande = max([1, ...array_values($zones)]);
@endphp

<x-equipe :titre="__('Espace équipe')">
    {{-- Lever de rideau : la journée en une séquence, jouée une fois par visite (resources/js/equipe-anime.js). --}}
    <div data-rideau>
    <section class="mt-4 rounded-3xl bg-vert-fonce p-5 text-creme sm:p-7" aria-labelledby="titre-jour">
        <p id="titre-jour" class="rideau-pas font-semibold text-or">{{ ucfirst(now('Africa/Douala')->locale(app()->getLocale())->translatedFormat('l j F')) }}</p>
        <p class="rideau-pas mt-2 flex items-baseline gap-3" style="--i: 1">
            <span data-compteur class="text-6xl font-bold leading-none tabular-nums">{{ $aTraiter }}</span>
            <span>{{ $aTraiter === 1 ? __('commande à traiter') : __('commandes à traiter') }}</span>
        </p>
        @if ($zones)
            <ul class="mt-5 max-w-md space-y-2 text-sm" aria-label="{{ __('Commandes à traiter par zone') }}">
                @foreach ($zones as $zone => $nombre)
                    <li class="rideau-pas" style="--i: {{ $loop->index + 2 }}">
                        <span class="flex justify-between gap-3"><span>{{ $zone !== '' ? $zone : __('Retrait en boutique') }}</span><span class="font-semibold">{{ $nombre }}</span></span>
                        <span class="mt-1 block h-2.5 rounded-full bg-vert" aria-hidden="true"><span class="rideau-barre block h-full rounded-full bg-or" style="width: {{ round($nombre / $plusGrande * 100) }}%; --i: {{ $loop->index }}"></span></span>
                    </li>
                @endforeach
            </ul>
        @endif
        <p class="mt-5 text-xs text-creme/80">
            {{ __('Connecté :') }} <strong>{{ $user->name }}</strong> · {{ __('Rôle :') }} <strong>{{ $role?->label() ?? $user->role }}</strong>
        </p>
    </section>

    @if ($news)
        <x-alerte-commandes :latest="$news['latest']"/>
    @endif

    <ul class="rideau-raccourcis mt-5 grid gap-3 sm:grid-cols-3">
        <li><a href="{{ route('staff.orders') }}" class="bloc block bg-white hover:border-vert"><strong class="text-vert">{{ $role === Role::Courier ? __('Mes livraisons') : __('Commandes') }}</strong><span class="mt-1 block text-sm text-neutral-600">{{ __(':n à traiter', ['n' => $aTraiter]) }}</span></a></li>
        @if (Ability::ManageCatalog->allows($role))
            <li><a href="{{ route('staff.products') }}" class="bloc block bg-white hover:border-vert"><strong class="text-vert">{{ __('Produits') }}</strong><span class="mt-1 block text-sm text-neutral-600">{{ __('Fiches, prix et publication') }}</span></a></li>
        @endif
        @if (Ability::ViewStock->allows($role))
            <li><a href="{{ route('staff.stock') }}" class="bloc block bg-white hover:border-vert"><strong class="text-vert">{{ __('Stock') }}</strong><span class="mt-1 block text-sm text-neutral-600">{{ Ability::AdjustStock->allows($role) ? __('Quantités, entrées et corrections') : __('Consultation des quantités') }}</span></a></li>
        @endif
        @if (Ability::ManageCatalog->allows($role))
            <li><a href="{{ route('staff.categories') }}" class="bloc block bg-white hover:border-vert"><strong class="text-vert">{{ __('Catégories') }}</strong><span class="mt-1 block text-sm text-neutral-600">{{ __('Rayons de la boutique') }}</span></a></li>
        @endif
        @if (Ability::ManageCatalog->allows($role))
            <li><a href="{{ route('staff.demand') }}" class="bloc block bg-white hover:border-vert"><strong class="text-vert">{{ __('Demande') }}</strong><span class="mt-1 block text-sm text-neutral-600">{{ __('Produits les plus demandés') }}</span></a></li>
        @endif
        @if (Ability::ManageDelivery->allows($role))
            <li><a href="{{ route('staff.delivery') }}" class="bloc block bg-white hover:border-vert"><strong class="text-vert">{{ __('Livraison') }}</strong><span class="mt-1 block text-sm text-neutral-600">{{ __('Zones, tarifs et points de retrait') }}</span></a></li>
        @endif
        @if (Ability::ManagePages->allows($role))
            <li><a href="{{ route('staff.pages') }}" class="bloc block bg-white hover:border-vert"><strong class="text-vert">{{ __('Pages') }}</strong><span class="mt-1 block text-sm text-neutral-600">{{ __('Conditions de vente, contact et autres textes') }}</span></a></li>
        @endif
        @if (Ability::ManageSettings->allows($role))
            <li><a href="{{ route('staff.settings') }}" class="bloc block bg-white hover:border-vert"><strong class="text-vert">{{ __('Réglages') }}</strong><span class="mt-1 block text-sm text-neutral-600">{{ __('Annonce, équipe, WhatsApp, paiements et e-mails') }}</span></a></li>
        @endif
    </ul>
    </div>
</x-equipe>
