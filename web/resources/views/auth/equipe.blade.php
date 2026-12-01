@php
    use App\Domain\Staff\Ability;
    use App\Domain\Staff\Role;

    $role = Role::tryFrom($user->role);
@endphp

<x-equipe :titre="__('Espace équipe')">
    <p class="mt-4 rounded-xl bg-creme p-4 text-sm">
        {{ __('Connecté :') }} <strong>{{ $user->name }}</strong><br>
        {{ __('Rôle :') }} <strong>{{ $role?->label() ?? $user->role }}</strong>
    </p>

    @if ($news)
        <x-alerte-commandes :latest="$news['latest']"/>
    @endif

    <ul class="mt-5 grid gap-3 sm:grid-cols-3">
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
</x-equipe>
