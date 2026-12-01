@push('scripts')
    @if ($firebase)
        @vite('resources/js/connexion.js')
    @endif
@endpush

<x-mise-en-page :titre="$invitation ? __('Invitation dans l’équipe') : ($staff ? __('Connexion de l’équipe') : __('Connexion'))">
    <div class="conteneur max-w-md py-10">
        <img src="/images/marque/logo-horizontal.webp" alt="Gaby Business &amp; Services — Yaoundé · Vos achats, notre expertise" width="800" height="236" class="mx-auto mb-8 h-auto w-full max-w-xs">
        <h1 class="text-2xl font-bold text-vert">{{ $invitation ? __('Invitation dans l’équipe') : ($staff ? __('Espace équipe') : __('Se connecter')) }}</h1>

        @if ($invitation && ! $invitationUsable)
            <p role="alert" class="mt-4 rounded-xl border border-epice p-4 text-sm font-semibold text-epice">{{ __('Cette invitation n’est plus valable. Demandez un nouveau lien au propriétaire.') }}</p>
        @elseif (! $firebase)
            <p class="mt-4 rounded-xl bg-creme p-4 text-sm">{{ __('La connexion n’est pas encore configurée.') }}</p>
        @else
            <div data-connexion="{{ json_encode($firebase) }}" @if ($invitation) data-invitation="{{ $invitation }}" @endif class="mt-4 space-y-4">
                @if ($firebase['emulator'])
                    <p class="rounded-xl border border-epice p-3 text-xs font-semibold text-epice">{{ __('Mode d’essai : émulateur Firebase local. N’utilisez que des comptes fictifs.') }}</p>
                @endif

                @if ($staff)
                    @if ($invitation)
                        <ol class="list-decimal space-y-1 rounded-xl bg-creme p-4 pl-8 text-sm">
                            <li>{{ __('Écrivez l’adresse e-mail qui a été invitée et choisissez un mot de passe (8 caractères au moins).') }}</li>
                            <li>{{ __('Appuyez sur « Créer mon mot de passe » : un e-mail de confirmation vous est envoyé.') }}</li>
                            <li>{{ __('Ouvrez le lien de cet e-mail (regardez aussi les indésirables), revenez sur cette page et appuyez sur « Se connecter ».') }}</li>
                        </ol>
                    @else
                        <p class="text-sm text-neutral-600">{{ __('Réservé au personnel de la boutique.') }}</p>
                    @endif
                    {{-- Les champs n’ont pas de nom : même sans JavaScript, rien ne part vers Laravel. --}}
                    <form method="post" data-formulaire-equipe class="space-y-3" novalidate>
                        <div>
                            <label for="equipe-email" class="block text-sm font-semibold">{{ __('Adresse e-mail') }}</label>
                            <input id="equipe-email" type="email" autocomplete="username" maxlength="255" class="mt-1 w-full rounded-xl border border-neutral-300 p-3 text-sm">
                        </div>
                        <div>
                            <label for="equipe-mot-de-passe" class="block text-sm font-semibold">{{ __('Mot de passe') }}</label>
                            <input id="equipe-mot-de-passe" type="password" autocomplete="current-password" maxlength="128" class="mt-1 w-full rounded-xl border border-neutral-300 p-3 text-sm">
                        </div>
                        @if ($invitation)
                            <button type="button" data-bouton-creer data-bouton-connexion class="bouton-secondaire w-full" disabled>{{ __('Créer mon mot de passe') }}</button>
                        @endif
                        <button type="submit" data-bouton-connexion class="bouton-principal w-full" disabled>{{ __('Se connecter') }}</button>
                        @if ($invitation)
                            <button type="button" data-bouton-oubli data-bouton-connexion class="w-full text-sm underline" disabled>{{ __('Mot de passe oublié') }}</button>
                        @endif
                    </form>
                @else
                    <p class="text-sm text-neutral-600">{{ __('La connexion est facultative : vous pouvez commander sans compte. Avec Google, vous retrouvez vos commandes et vos favoris.') }}</p>
                    <button type="button" data-bouton-google data-bouton-connexion class="bouton-principal w-full" disabled>{{ __('Continuer avec Google') }}</button>
                @endif

                <p data-message role="alert" class="text-sm font-semibold text-epice" hidden></p>
                <p data-information role="status" class="rounded-xl border border-vert p-3 text-sm font-semibold text-vert" hidden></p>
            </div>
        @endif

        <noscript><p class="mt-4 text-sm font-semibold text-epice">{{ __('JavaScript est nécessaire pour se connecter.') }}</p></noscript>

        <p class="mt-8 text-sm">
            @if ($staff)
                <a href="{{ route('login') }}" class="underline">{{ __('Je suis client') }}</a>
            @else
                <a href="{{ route('staff.login') }}" class="underline">{{ __('Se connecter autrement') }}</a>
            @endif
        </p>
    </div>
</x-mise-en-page>
