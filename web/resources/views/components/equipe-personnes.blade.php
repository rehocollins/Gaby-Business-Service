@props(['members', 'invitations', 'disabled'])

@php
    use App\Domain\Staff\ManageStaff;
    use App\Domain\Staff\Role;

    $nouvelle = session('invitation');
    if ($nouvelle) {
        // Le message part à la personne invitée : en français, comme les autres messages de la boutique.
        $texte = "Bonjour {$nouvelle['name']}, voici votre invitation pour l’espace équipe de Gaby Business & Services (valable ".ManageStaff::VALID_DAYS." jours, une seule fois) :\n{$nouvelle['url']}\nOuvrez ce lien et suivez les 3 étapes avec l’adresse {$nouvelle['email']}.";
    }
@endphp

<section id="equipe" class="bloc mt-5 max-w-xl bg-white" aria-labelledby="titre-equipe">
    <h2 id="titre-equipe" class="font-bold">{{ __('Personnes de l’équipe') }}</h2>
    <p class="mt-1 text-sm text-neutral-600">{{ __('Ajoutez une personne par son e-mail pour qu’elle puisse aussi faire des modifications. Elle choisit elle-même son mot de passe : vous ne le voyez jamais.') }}</p>

    @if ($nouvelle)
        <div class="mt-3 rounded-xl border-2 border-vert p-3">
            <p class="text-sm font-semibold">{{ __('Lien d’invitation pour :nom (montré une seule fois) :', ['nom' => $nouvelle['name']]) }}</p>
            <label for="lien-invitation" class="sr-only">{{ __('Lien d’invitation') }}</label>
            <input id="lien-invitation" type="text" readonly value="{{ $nouvelle['url'] }}" class="mt-2 w-full rounded-xl border border-neutral-300 bg-creme p-3 text-xs">
            <div class="mt-2 flex flex-wrap gap-2">
                <a href="mailto:{{ rawurlencode($nouvelle['email']) }}?subject={{ rawurlencode('Invitation dans l’équipe Gaby') }}&body={{ rawurlencode($texte) }}" class="bouton-principal">{{ __('Envoyer par e-mail') }}</a>
                <a href="https://wa.me/?text={{ rawurlencode($texte) }}" target="_blank" rel="noopener noreferrer" class="bouton-secondaire">{{ __('Envoyer par WhatsApp') }}</a>
            </div>
            <p class="mt-2 text-xs text-neutral-600">{{ __('« Envoyer par e-mail » ouvre votre messagerie : rien ne part sans vous. N’envoyez ce lien qu’à cette personne.') }}</p>
        </div>
    @endif

    <ul class="mt-4 divide-y divide-neutral-200 border-y border-neutral-200">
        @foreach ($members as $personne)
            @php $role = Role::tryFrom($personne->role); @endphp
            <li class="py-3 text-sm">
                <p class="font-semibold break-words">{{ $personne->name }}</p>
                @if ($personne->email)<p class="break-all text-neutral-600">{{ $personne->email }}</p>@endif
                @if ($role === Role::Owner)
                    <p class="mt-1">{{ $role->label() }} · {{ __('tous les droits') }}</p>
                @else
                    <form method="post" action="{{ route('staff.settings.member', $personne->id) }}" class="mt-2 flex flex-wrap items-end gap-2">
                        @csrf
                        @method('PUT')
                        <label class="font-semibold">{{ __('Droits') }}
                            <select name="role" class="mt-1 block rounded-xl border border-neutral-300 bg-white p-3 text-sm font-normal">
                                @foreach (ManageStaff::ASSIGNABLE as $choix)
                                    <option value="{{ $choix->value }}" @selected($choix === $role)>{{ $choix->label() }}</option>
                                @endforeach
                                <option value="{{ Role::Customer->value }}">{{ __('Retirer de l’équipe') }}</option>
                            </select>
                        </label>
                        <button class="bouton-secondaire">{{ __('Enregistrer') }}</button>
                    </form>
                    <form method="post" action="{{ route('staff.settings.account', $personne->id) }}" class="mt-2">
                        @csrf
                        @method('PUT')
                        <button name="compte" value="desactiver" class="text-sm font-semibold text-epice underline">{{ __('Désactiver le compte') }}</button>
                    </form>
                @endif
            </li>
        @endforeach
    </ul>

    @if ($disabled->isNotEmpty())
        <h3 class="mt-4 text-sm font-bold">{{ __('Comptes désactivés') }}</h3>
        <ul class="mt-2 space-y-2">
            @foreach ($disabled as $personne)
                <li class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-neutral-200 p-3 text-sm">
                    <span class="break-words">{{ $personne->name }} · {{ Role::tryFrom($personne->role)?->label() }}</span>
                    <form method="post" action="{{ route('staff.settings.account', $personne->id) }}">
                        @csrf
                        @method('PUT')
                        <button name="compte" value="reactiver" class="font-semibold text-vert underline">{{ __('Réactiver') }}</button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($invitations->isNotEmpty())
        <h3 class="mt-4 text-sm font-bold">{{ __('Invitations en attente') }}</h3>
        <ul class="mt-2 space-y-3">
            @foreach ($invitations as $attente)
                <li class="rounded-xl bg-creme p-3 text-sm">
                    <p class="break-words"><strong>{{ $attente->name }}</strong> · {{ Role::tryFrom($attente->role)?->label() }}</p>
                    <p class="break-all text-neutral-600">{{ $attente->email }}</p>
                    <p class="text-xs text-neutral-600">{{ __('Valable jusqu’au :date', ['date' => \Carbon\CarbonImmutable::parse($attente->expires_at, 'UTC')->timezone('Africa/Douala')->format('d/m/Y H:i')]) }}</p>
                    <form method="post" action="{{ route('staff.settings.invitation.cancel', $attente->id) }}" class="mt-2">
                        @csrf
                        @method('DELETE')
                        <button class="font-semibold text-epice underline">{{ __('Annuler l’invitation') }}</button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif

    <h3 class="mt-5 text-sm font-bold">{{ __('Ajouter une personne') }}</h3>
    <form method="post" action="{{ route('staff.settings.invite') }}" class="mt-2 space-y-3" novalidate>
        @csrf
        <div>
            <label for="staff_name" class="block text-sm font-semibold">{{ __('Son nom') }}</label>
            <input id="staff_name" name="staff_name" type="text" autocomplete="off" maxlength="100" value="{{ old('staff_name') }}" @error('staff_name') aria-invalid="true" @enderror class="mt-1 w-full rounded-xl border border-neutral-300 bg-white p-3 text-sm">
        </div>
        <div>
            <label for="staff_email" class="block text-sm font-semibold">{{ __('Son adresse e-mail') }}</label>
            <input id="staff_email" name="staff_email" type="email" autocomplete="off" maxlength="191" value="{{ old('staff_email') }}" @error('staff_email') aria-invalid="true" @enderror class="mt-1 w-full rounded-xl border border-neutral-300 bg-white p-3 text-sm">
        </div>
        <div>
            <label for="staff_role" class="block text-sm font-semibold">{{ __('Ses droits') }}</label>
            <select id="staff_role" name="staff_role" aria-describedby="aide-droits" class="mt-1 w-full rounded-xl border border-neutral-300 bg-white p-3 text-sm">
                @foreach (ManageStaff::ASSIGNABLE as $choix)
                    <option value="{{ $choix->value }}" @selected(old('staff_role', Role::Manager->value) === $choix->value)>{{ $choix->label() }}</option>
                @endforeach
            </select>
            <ul id="aide-droits" class="mt-1 space-y-1 text-xs text-neutral-600">
                <li>{{ __('Gérant : produits, prix, stock, commandes, paiements, livraison et pages.') }}</li>
                <li>{{ __('Préparateur-vendeur : prépare les commandes et consulte le stock.') }}</li>
                <li>{{ __('Livreur : voit seulement les livraisons qu’on lui confie.') }}</li>
                <li>{{ __('Aucun d’eux n’accède aux Réglages ni à la liste des personnes.') }}</li>
            </ul>
        </div>
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm_staff" value="1" class="mt-1 size-4 accent-vert"> {{ __('Je connais cette personne : elle pourra voir des commandes et des coordonnées de clients.') }}</label>
        <button class="bouton-principal w-full">{{ __('Créer l’invitation') }}</button>
    </form>
</section>
