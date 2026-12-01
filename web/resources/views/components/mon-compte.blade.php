@props(['user', 'profile'])

@if (session('succes'))
    <p role="status" class="mt-4 rounded-xl border border-vert p-3 text-sm font-semibold text-vert">{{ session('succes') }}</p>
@endif
@if ($errors->any())
    <div role="alert" class="mt-4 rounded-xl border border-epice p-3 text-sm font-semibold text-epice">
        @foreach ($errors->all() as $erreur)<p>{{ $erreur }}</p>@endforeach
    </div>
@endif

<div class="mt-10 grid items-start gap-6 lg:grid-cols-2">
    <details class="rounded-xl border border-neutral-200 p-4 text-sm">
        <summary class="cursor-pointer font-bold text-vert">{{ __('Mes coordonnées') }}</summary>
        <p class="mt-2 text-neutral-600">{{ __('Elles remplissent d’avance la page de livraison. Elles ne sont gardées que si vous le demandez.') }}</p>
        <form method="post" action="{{ route('account.profile') }}" class="mt-3 space-y-2">
            @csrf
            @method('PUT')
            @foreach (['contact' => __('Téléphone ou e-mail'), 'first_name' => __('Prénom'), 'last_name' => __('Nom'), 'whatsapp_phone' => __('Contact WhatsApp'), 'secondary_phone' => __('2ᵉ numéro ou celui d’un proche'), 'neighborhood' => __('Quartier'), 'landmark' => __('Point de repère')] as $champ => $libelle)
                <label class="block font-semibold">{{ $libelle }}<input name="{{ $champ }}" maxlength="255" value="{{ old($champ, $profile?->$champ) }}" class="saisie font-normal"></label>
            @endforeach
            <button class="bouton-secondaire w-full">{{ __('Enregistrer mes coordonnées') }}</button>
        </form>
        @if ($profile)
            <form method="post" action="{{ route('account.profile.delete') }}" class="mt-2">
                @csrf
                @method('DELETE')
                <button class="font-semibold text-epice underline">{{ __('Effacer mes coordonnées') }}</button>
            </form>
        @endif
    </details>

    <details class="rounded-xl border border-neutral-200 p-4 text-sm">
        <summary class="cursor-pointer font-bold text-vert">{{ __('Mes accords') }}</summary>
        <p class="mt-2 text-neutral-600">{{ __('Facultatif, et retirable à tout moment. La boutique n’envoie aucune offre pour le moment.') }}</p>
        <form method="post" action="{{ route('account.consents') }}" class="mt-3 space-y-2">
            @csrf
            @method('PUT')
            <label class="flex gap-2"><input type="checkbox" name="offres[]" value="email" @checked($user->email_offers_consent_at !== null) class="mt-1 size-4 accent-vert"> {{ __('Recevoir des offres par e-mail') }}</label>
            <label class="flex gap-2"><input type="checkbox" name="offres[]" value="whatsapp" @checked($user->whatsapp_offers_consent_at !== null) class="mt-1 size-4 accent-vert"> {{ __('Recevoir des offres par WhatsApp') }}</label>
            <button class="bouton-secondaire w-full">{{ __('Enregistrer mes choix') }}</button>
        </form>
    </details>

    <details class="rounded-xl border border-neutral-200 p-4 text-sm lg:col-span-2">
        <summary class="cursor-pointer font-semibold text-epice">{{ __('Supprimer mon compte') }}</summary>
        <p class="mt-2">{{ __('Vos coordonnées, vos accords, vos favoris, votre panier et vos avis non publiés sont effacés. Vos avis publiés restent sans votre nom. Vos commandes sont gardées sans vos données personnelles. C’est définitif.') }}</p>
        <p class="mt-1 text-neutral-600">{{ __('Impossible tant qu’une commande ou un retour est en cours, ou qu’une somme reste due.') }}</p>
        <form method="post" action="{{ route('account.destroy') }}" class="mt-3 space-y-2">
            @csrf
            @method('DELETE')
            <label class="block font-semibold">{{ __('Écrivez SUPPRIMER pour confirmer') }}<input name="confirmation" autocomplete="off" maxlength="20" class="saisie font-normal"></label>
            <button class="bouton-secondaire !border-epice !text-epice">{{ __('Supprimer définitivement mon compte') }}</button>
        </form>
    </details>
</div>
