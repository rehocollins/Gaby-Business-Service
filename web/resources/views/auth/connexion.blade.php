@push('scripts')
    @if ($firebase)
        @vite('resources/js/connexion.js')
    @endif
@endpush

<x-mise-en-page :titre="$staff ? 'Connexion de l’équipe' : 'Connexion'">
    <div class="conteneur max-w-md py-10">
        <img src="/images/marque/logo-horizontal.webp" alt="Gaby Business &amp; Services — Yaoundé · Vos achats, notre expertise" width="800" height="236" class="mx-auto mb-8 h-auto w-full max-w-xs">
        <h1 class="text-2xl font-bold text-vert">{{ $staff ? 'Espace équipe' : 'Se connecter' }}</h1>

        @if (! $firebase)
            <p class="mt-4 rounded-xl bg-creme p-4 text-sm">La connexion n’est pas encore configurée.</p>
        @else
            <div data-connexion="{{ json_encode($firebase) }}" class="mt-4 space-y-4">
                @if ($firebase['emulator'])
                    <p class="rounded-xl border border-epice p-3 text-xs font-semibold text-epice">Mode d’essai : émulateur Firebase local. N’utilisez que des comptes fictifs.</p>
                @endif

                @if ($staff)
                    <p class="text-sm text-neutral-600">Réservé au personnel de la boutique.</p>
                    {{-- Les champs n’ont pas de nom : même sans JavaScript, rien ne part vers Laravel. --}}
                    <form method="post" data-formulaire-equipe class="space-y-3" novalidate>
                        <div>
                            <label for="equipe-email" class="block text-sm font-semibold">Adresse e-mail</label>
                            <input id="equipe-email" type="email" autocomplete="username" maxlength="255" class="mt-1 w-full rounded-xl border border-neutral-300 p-3 text-sm">
                        </div>
                        <div>
                            <label for="equipe-mot-de-passe" class="block text-sm font-semibold">Mot de passe</label>
                            <input id="equipe-mot-de-passe" type="password" autocomplete="current-password" maxlength="128" class="mt-1 w-full rounded-xl border border-neutral-300 p-3 text-sm">
                        </div>
                        <button type="submit" data-bouton-connexion class="bouton-principal w-full" disabled>Se connecter</button>
                    </form>
                @else
                    <p class="text-sm text-neutral-600">La connexion est facultative : vous pouvez commander sans compte. Avec Google, vous retrouvez vos commandes et vos favoris.</p>
                    <button type="button" data-bouton-google data-bouton-connexion class="bouton-principal w-full" disabled>Continuer avec Google</button>
                @endif

                <p data-message role="alert" class="text-sm font-semibold text-epice" hidden></p>
            </div>
        @endif

        <noscript><p class="mt-4 text-sm font-semibold text-epice">JavaScript est nécessaire pour se connecter.</p></noscript>

        <p class="mt-8 text-sm">
            @if ($staff)
                <a href="{{ route('login') }}" class="underline">Je suis client</a>
            @else
                <a href="{{ route('staff.login') }}" class="underline">Se connecter autrement</a>
            @endif
        </p>
    </div>
</x-mise-en-page>
