<x-equipe :titre="__('Réglages')">
    <section class="bloc mt-4 max-w-xl bg-white" aria-labelledby="titre-annonce">
        <h2 id="titre-annonce" class="font-bold">{{ __('Annonce dans la bande rouge') }}</h2>
        <p class="mt-1 text-sm text-neutral-600">{{ __('Une courte annonce affichée en haut de toutes les pages de la boutique : fermeture, nouveauté, offre… Laissez vide pour la retirer.') }}</p>
        <p class="mt-3 text-sm">{{ __('Annonce affichée :') }} <strong class="break-words">{{ $announcementFr !== '' ? $announcementFr : __('aucune') }}</strong></p>
        <form method="post" action="{{ route('staff.settings.announcement') }}" class="mt-3 space-y-3">
            @csrf
            @method('PUT')
            <div>
                <label for="announcement" class="block text-sm font-semibold">{{ __('Annonce en français') }}</label>
                <textarea id="announcement" name="announcement" rows="2" maxlength="200" lang="fr" aria-describedby="aide-annonce" @error('announcement') aria-invalid="true" @enderror class="saisie mt-1">{{ old('announcement', $announcementFr) }}</textarea>
                <p id="aide-annonce" class="mt-1 text-xs text-neutral-600">{{ __('200 caractères au plus. N’y mettez pas d’information privée.') }}</p>
            </div>
            <div>
                <label for="announcement_en" class="block text-sm font-semibold">{{ __('Annonce en anglais (facultatif)') }}</label>
                <textarea id="announcement_en" name="announcement_en" rows="2" maxlength="200" lang="en" aria-describedby="aide-annonce-en" @error('announcement_en') aria-invalid="true" @enderror class="saisie mt-1">{{ old('announcement_en', $announcementEn) }}</textarea>
                <p id="aide-annonce-en" class="mt-1 text-xs text-neutral-600">{{ __('Sans version anglaise, les visiteurs en anglais lisent le texte français.') }}</p>
            </div>
            <button class="bouton-principal w-full">{{ __('Enregistrer l’annonce') }}</button>
        </form>
    </section>

    <section class="bloc mt-5 max-w-xl bg-white" aria-labelledby="titre-whatsapp">

        <h2 id="titre-whatsapp" class="font-bold">{{ __('Numéro WhatsApp de la boutique') }}</h2>
        <p class="mt-1 text-sm text-neutral-600">{{ __('Après leur commande, les clients envoient le récapitulatif à ce numéro. Il apparaît dans le lien du bouton « Envoyer sur WhatsApp ».') }}</p>

        <p class="mt-3 text-sm">{{ __('Numéro actuel :') }}
            @if ($number)
                <strong>{{ $number }}</strong>
            @else
                <strong class="text-epice">{{ __('aucun') }}</strong> {{ __('(les clients peuvent seulement copier le récapitulatif)') }}
            @endif
        </p>
        @if ($test)
            <a href="{{ $test }}" target="_blank" rel="noopener noreferrer" class="bouton-secondaire mt-2">{{ __('Tester ce numéro sur WhatsApp') }}</a>
            <p class="mt-1 text-xs text-neutral-600">{{ __('WhatsApp s’ouvre avec un message d’essai. Vérifiez que la conversation est bien celle de la boutique. Rien n’est envoyé sans vous.') }}</p>
        @endif

        <form method="post" action="{{ route('staff.settings.whatsapp') }}" class="mt-5 space-y-3 border-t border-neutral-200 pt-4">
            @csrf
            @method('PUT')
            <div>
                <label for="numero" class="block text-sm font-semibold">{{ __('Nouveau numéro') }}</label>
                <input id="numero" name="numero" type="tel" inputmode="tel" autocomplete="off" maxlength="30" value="{{ old('numero') }}" aria-describedby="aide-numero" @error('numero') aria-invalid="true" @enderror class="mt-1 w-full rounded-xl border border-neutral-300 bg-white p-3 text-sm">
                <p id="aide-numero" class="mt-1 text-xs text-neutral-600">{{ __('9 chiffres pour un numéro du Cameroun, ou + et l’indicatif pour un autre pays. Laissez vide pour retirer le numéro.') }}</p>
            </div>
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm" value="1" class="mt-1 size-4 accent-vert"> {{ __('J’ai relu : c’est bien le numéro de la boutique (ou je veux le retirer).') }}</label>
            <button class="bouton-principal w-full">{{ __('Enregistrer le numéro') }}</button>
        </form>
    </section>

    <section class="bloc mt-5 max-w-xl bg-white" aria-labelledby="titre-paiements">
        <h2 id="titre-paiements" class="font-bold">{{ __('Moyens de paiement acceptés') }}</h2>
        <p class="mt-1 text-sm text-neutral-600">{{ __('Ils sont annoncés aux clients.') }} @if ($paymentConfirmed === null)<strong class="text-epice">{{ __('Pas encore confirmés : la boutique affiche « moyens à confirmer ».') }}</strong>@endif</p>
        <form method="post" action="{{ route('staff.settings.payment') }}" class="mt-3 space-y-2">
            @csrf
            @method('PUT')
            @foreach (\App\Domain\Settings\PaymentMethods::LABELS as $valeur => $libelle)
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="methods[]" value="{{ $valeur }}" @checked(in_array($valeur, $paymentConfirmed ?? [], true)) class="size-4 accent-vert"> {{ __($libelle) }}</label>
            @endforeach
            <button class="bouton-principal w-full">{{ __('Confirmer ces moyens') }}</button>
        </form>
    </section>

    <x-equipe-personnes :members="$members" :invitations="$invitations" :disabled="$disabled"/>

    <p class="mt-4 max-w-xl"><a href="{{ route('staff.audit') }}" class="text-sm font-semibold text-vert underline">{{ __('Voir le journal des actions') }}</a></p>

    <section class="bloc mt-5 max-w-xl bg-white" aria-labelledby="titre-email">
        <h2 id="titre-email" class="font-bold">{{ __('E-mail pour recevoir les commandes') }}</h2>
        <p class="mt-1 text-sm text-neutral-600">{{ __('Chaque nouvelle commande est envoyée à cette adresse, avec le nom, le numéro et le quartier du client. Mettez une boîte que vous seul consultez.') }}</p>
        @unless ($canSend)
            <p class="mt-3 rounded-xl border border-epice p-3 text-sm font-semibold text-epice">{{ __('L’envoi d’e-mails n’est pas encore configuré sur ce serveur : pour l’instant,') }} <strong>{{ __('rien n’arrivera dans votre boîte') }}</strong>. {{ __('Les réglages MAIL_ du fichier .env sont à remplir (voir le guide d’installation).') }}</p>
        @endunless

        <p class="mt-3 text-sm">{{ __('Adresse actuelle :') }} <strong class="break-all">{{ $email ?? __('aucune') }}</strong></p>
        @if ($email && $canSend)
            <form method="post" action="{{ route('staff.settings.email.test') }}" class="mt-2">
                @csrf
                <button class="bouton-secondaire">{{ __('M’envoyer un e-mail d’essai') }}</button>
            </form>
        @endif

        <form method="post" action="{{ route('staff.settings.email') }}" class="mt-5 space-y-3 border-t border-neutral-200 pt-4" novalidate>
            @csrf
            @method('PUT')
            <div>
                <label for="email" class="block text-sm font-semibold">{{ __('Nouvelle adresse') }}</label>
                <input id="email" name="email" type="email" autocomplete="email" maxlength="191" value="{{ old('email') }}" aria-describedby="aide-email" @error('email') aria-invalid="true" @enderror class="mt-1 w-full rounded-xl border border-neutral-300 bg-white p-3 text-sm">
                <p id="aide-email" class="mt-1 text-xs text-neutral-600">{{ __('Laissez vide pour ne plus recevoir d’e-mails.') }}</p>
            </div>
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm_email" value="1" class="mt-1 size-4 accent-vert"> {{ __('J’ai relu : cette adresse peut recevoir les coordonnées des clients (ou je veux la retirer).') }}</label>
            <button class="bouton-principal w-full">{{ __('Enregistrer l’adresse') }}</button>
        </form>
    </section>
</x-equipe>
