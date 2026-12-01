@php
    use App\Domain\Staff\Ability;
    use App\Domain\Staff\Role;

    $libelles = ['owner' => 'Propriétaire', 'manager' => 'Gérant', 'preparer' => 'Préparateur-vendeur', 'courier' => 'Livreur'];
    $role = Role::tryFrom($user->role);
@endphp

<x-equipe titre="Espace équipe">
    <p class="mt-4 rounded-xl bg-creme p-4 text-sm">
        Connecté : <strong>{{ $user->name }}</strong><br>
        Rôle : <strong>{{ $libelles[$user->role] ?? $user->role }}</strong>
    </p>

    <ul class="mt-5 grid gap-3 sm:grid-cols-3">
        <li><a href="{{ route('staff.orders') }}" class="bloc block bg-white hover:border-vert"><strong class="text-vert">{{ $role === Role::Courier ? 'Mes livraisons' : 'Commandes' }}</strong><span class="mt-1 block text-sm text-neutral-600">{{ $aTraiter }} à traiter</span></a></li>
        @if (Ability::ManageCatalog->allows($role))
            <li><a href="{{ route('staff.products') }}" class="bloc block bg-white hover:border-vert"><strong class="text-vert">Produits</strong><span class="mt-1 block text-sm text-neutral-600">Fiches, prix et publication</span></a></li>
        @endif
        @if (Ability::ViewStock->allows($role))
            <li><a href="{{ route('staff.stock') }}" class="bloc block bg-white hover:border-vert"><strong class="text-vert">Stock</strong><span class="mt-1 block text-sm text-neutral-600">{{ Ability::AdjustStock->allows($role) ? 'Quantités, entrées et corrections' : 'Consultation des quantités' }}</span></a></li>
        @endif
        @if (Ability::ManageCatalog->allows($role))
            <li><a href="{{ route('staff.categories') }}" class="bloc block bg-white hover:border-vert"><strong class="text-vert">Catégories</strong><span class="mt-1 block text-sm text-neutral-600">Rayons de la boutique</span></a></li>
        @endif
        @if (Ability::ManageCatalog->allows($role))
            <li><a href="{{ route('staff.demand') }}" class="bloc block bg-white hover:border-vert"><strong class="text-vert">Demande</strong><span class="mt-1 block text-sm text-neutral-600">Produits les plus demandés</span></a></li>
        @endif
        @if (Ability::ManageDelivery->allows($role))
            <li><a href="{{ route('staff.delivery') }}" class="bloc block bg-white hover:border-vert"><strong class="text-vert">Livraison</strong><span class="mt-1 block text-sm text-neutral-600">Zones, tarifs et points de retrait</span></a></li>
        @endif
        @if (Ability::ManageSettings->allows($role))
            <li><a href="{{ route('staff.settings') }}" class="bloc block bg-white hover:border-vert"><strong class="text-vert">Réglages</strong><span class="mt-1 block text-sm text-neutral-600">Numéro WhatsApp de la boutique</span></a></li>
        @endif
    </ul>
</x-equipe>
