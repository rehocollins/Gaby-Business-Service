<x-equipe titre="Réglages">
    <section class="bloc mt-4 max-w-xl bg-white" aria-labelledby="titre-whatsapp">
        <h2 id="titre-whatsapp" class="font-bold">Numéro WhatsApp de la boutique</h2>
        <p class="mt-1 text-sm text-neutral-600">Après leur commande, les clients envoient le récapitulatif à ce numéro. Il apparaît dans le lien du bouton « Envoyer sur WhatsApp ».</p>

        <p class="mt-3 text-sm">Numéro actuel :
            @if ($number)
                <strong>{{ $number }}</strong>
            @else
                <strong class="text-epice">aucun</strong> (les clients peuvent seulement copier le récapitulatif)
            @endif
        </p>
        @if ($test)
            <a href="{{ $test }}" target="_blank" rel="noopener noreferrer" class="bouton-secondaire mt-2">Tester ce numéro sur WhatsApp</a>
            <p class="mt-1 text-xs text-neutral-600">WhatsApp s’ouvre avec un message d’essai. Vérifiez que la conversation est bien celle de la boutique. Rien n’est envoyé sans vous.</p>
        @endif

        <form method="post" action="{{ route('staff.settings.whatsapp') }}" class="mt-5 space-y-3 border-t border-neutral-200 pt-4">
            @csrf
            @method('PUT')
            <div>
                <label for="numero" class="block text-sm font-semibold">Nouveau numéro</label>
                <input id="numero" name="numero" type="tel" inputmode="tel" autocomplete="off" maxlength="30" value="{{ old('numero') }}" aria-describedby="aide-numero" @error('numero') aria-invalid="true" @enderror class="mt-1 w-full rounded-xl border border-neutral-300 bg-white p-3 text-sm">
                <p id="aide-numero" class="mt-1 text-xs text-neutral-600">9 chiffres pour un numéro du Cameroun, ou + et l’indicatif pour un autre pays. Laissez vide pour retirer le numéro.</p>
            </div>
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm" value="1" class="mt-1 size-4 accent-vert"> J’ai relu : c’est bien le numéro de la boutique (ou je veux le retirer).</label>
            <button class="bouton-principal w-full">Enregistrer le numéro</button>
        </form>
    </section>

    <section class="bloc mt-5 max-w-xl bg-white" aria-labelledby="titre-email">
        <h2 id="titre-email" class="font-bold">E-mail pour recevoir les commandes</h2>
        <p class="mt-1 text-sm text-neutral-600">Chaque nouvelle commande est envoyée à cette adresse, avec le nom, le numéro et le quartier du client. Mettez une boîte que vous seul consultez.</p>
        @unless ($canSend)
            <p class="mt-3 rounded-xl border border-epice p-3 text-sm font-semibold text-epice">L’envoi d’e-mails n’est pas encore configuré sur ce serveur : pour l’instant, <strong>rien n’arrivera dans votre boîte</strong>. Les réglages MAIL_ du fichier .env sont à remplir (voir le guide d’installation).</p>
        @endunless

        <p class="mt-3 text-sm">Adresse actuelle : <strong class="break-all">{{ $email ?? 'aucune' }}</strong></p>
        @if ($email && $canSend)
            <form method="post" action="{{ route('staff.settings.email.test') }}" class="mt-2">
                @csrf
                <button class="bouton-secondaire">M’envoyer un e-mail d’essai</button>
            </form>
        @endif

        <form method="post" action="{{ route('staff.settings.email') }}" class="mt-5 space-y-3 border-t border-neutral-200 pt-4" novalidate>
            @csrf
            @method('PUT')
            <div>
                <label for="email" class="block text-sm font-semibold">Nouvelle adresse</label>
                <input id="email" name="email" type="email" autocomplete="email" maxlength="191" value="{{ old('email') }}" aria-describedby="aide-email" @error('email') aria-invalid="true" @enderror class="mt-1 w-full rounded-xl border border-neutral-300 bg-white p-3 text-sm">
                <p id="aide-email" class="mt-1 text-xs text-neutral-600">Laissez vide pour ne plus recevoir d’e-mails.</p>
            </div>
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm_email" value="1" class="mt-1 size-4 accent-vert"> J’ai relu : cette adresse peut recevoir les coordonnées des clients (ou je veux la retirer).</label>
            <button class="bouton-principal w-full">Enregistrer l’adresse</button>
        </form>
    </section>
</x-equipe>
