<x-mise-en-page titre="Mon compte">
    <div class="conteneur max-w-md py-10">
        <h1 class="text-2xl font-bold text-vert">Mon compte</h1>

        <dl class="mt-4 space-y-2 rounded-xl bg-creme p-4 text-sm">
            <div><dt class="font-semibold">Nom</dt><dd>{{ $user->name }}</dd></div>
            @if ($user->email)
                <div><dt class="font-semibold">Adresse e-mail</dt><dd class="break-all">{{ $user->email }}</dd></div>
            @endif
            <div><dt class="font-semibold">Connexion</dt><dd>{{ $google ? 'Google' : 'E-mail et mot de passe (équipe)' }}</dd></div>
        </dl>

        <p class="mt-4 text-sm text-neutral-600">Les commandes, adresses et favoris ne sont pas encore disponibles.</p>

        <form method="post" action="{{ route('logout') }}" class="mt-6">
            @csrf
            <button class="bouton-secondaire w-full">Se déconnecter</button>
        </form>
    </div>
</x-mise-en-page>
