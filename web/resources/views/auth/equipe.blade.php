@php
    $libelles = ['owner' => 'Propriétaire', 'manager' => 'Gérant', 'preparer' => 'Préparateur-vendeur', 'courier' => 'Livreur'];
@endphp

<x-mise-en-page titre="Espace équipe">
    <div class="conteneur max-w-md py-10">
        <h1 class="text-2xl font-bold text-vert">Espace équipe</h1>

        <p class="mt-4 rounded-xl bg-creme p-4 text-sm">
            Connecté : <strong>{{ $user->name }}</strong><br>
            Rôle : <strong>{{ $libelles[$user->role] ?? $user->role }}</strong>
        </p>

        <p class="mt-4 text-sm text-neutral-600">L’administration du catalogue, du stock et des commandes reste à construire.</p>

        <form method="post" action="{{ route('logout') }}" class="mt-6">
            @csrf
            <button class="bouton-secondaire w-full">Se déconnecter</button>
        </form>
    </div>
</x-mise-en-page>
