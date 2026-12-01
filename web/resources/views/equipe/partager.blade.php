@php
    $reseaux = [
        // clé => [nom, adresse du site, ce qu'il faut savoir]
        'whatsapp' => ['WhatsApp', null, __('Pour un statut, un groupe ou une discussion.')],
        'facebook' => ['Facebook', 'https://www.facebook.com/', __('Facebook ne reprend pas toujours le texte : collez-le dans votre publication.')],
        'instagram' => ['Instagram', 'https://www.instagram.com/', __('Une image est nécessaire : l’affiche suffit. Collez le texte dans la légende.')],
        'tiktok' => ['TikTok', 'https://www.tiktok.com/upload', __('Une image est nécessaire (publication « photo ») : l’affiche au format « Statut » convient. Collez le texte dans la description.')],
    ];
@endphp

<x-equipe :titre="__('Partager : :nom', ['nom' => $product->name])">
    <p class="mt-1 text-sm"><a href="{{ route('staff.product', $product->id) }}" class="underline">← {{ __('Retour à la fiche') }}</a></p>
    <p class="mt-3 max-w-2xl text-sm text-neutral-600">{{ __('Cette page prépare le texte, l’affiche et les photos.') }} <strong>{{ __('Rien n’est publié à votre place') }}</strong> : {{ __('vous appuyez vous-même sur « Publier » dans le réseau choisi. Aucun mot de passe de vos réseaux ne vous est demandé.') }} {{ __('Le texte et l’affiche destinés aux clients restent en français.') }}</p>

    @unless ($product->published)
        <p class="mt-3 max-w-2xl rounded-xl border border-epice bg-white p-3 text-sm font-semibold text-epice">{{ __('Attention : ce produit n’est pas publié dans votre boutique.') }}</p>
    @endunless

    <form method="get" class="bloc mt-5 max-w-2xl bg-white">
        <h2 class="font-bold">{{ __('1. Ce que le texte et l’affiche contiennent') }}</h2>
        <p class="mt-1 text-sm text-neutral-600">{{ __('La description va seulement dans le texte : elle est trop longue pour l’affiche.') }}</p>
        <input type="hidden" name="choix" value="1">
        <div class="mt-2 flex flex-wrap gap-x-5 gap-y-2 text-sm">
            @foreach (\App\Domain\Catalog\ShareText::PARTS as $cle => $libelle)
                <label class="flex items-center gap-2">
                    <input type="checkbox" name="contenu[]" value="{{ $cle }}" @checked(in_array($cle, $parts, true)) class="size-4 accent-vert">
                    {{ __($libelle) }}
                </label>
            @endforeach
        </div>
        @if ($noWholesale)
            <p class="mt-2 text-sm text-neutral-600">{{ __('Aucun prix de gros n’est enregistré pour ce produit : il n’apparaît donc pas.') }} <a href="{{ route('staff.product', $product->id) }}" class="underline">{{ __('L’ajouter') }}</a></p>
        @endif
        <button class="bouton-secondaire mt-3">{{ __('Refaire le texte et l’affiche') }}</button>
    </form>

    <section class="bloc mt-5 max-w-2xl bg-white" aria-labelledby="titre-texte">
        <h2 id="titre-texte" class="font-bold">{{ __('2. Le texte') }}</h2>
        <label class="mt-1 block text-sm text-neutral-600" for="texte-partage">{{ __('Vous pouvez le modifier, par exemple pour dire comment commander. Vos retouches ne sont pas enregistrées.') }}</label>
        <textarea id="texte-partage" rows="14" class="saisie">{{ $text }}</textarea>
        <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
            <button type="button" class="bouton-secondaire" data-copier>{{ __('Copier le texte') }}</button>
            <span class="text-xs text-neutral-600"><span data-compteur>{{ mb_strlen($text) }}</span> {{ __('caractères (Instagram en accepte 2 200 au plus)') }}</span>
        </div>
        @if (in_array('quantite', $parts, true))
            <p class="mt-2 text-xs text-neutral-600">{{ __('La quantité est celle d’aujourd’hui : une publication déjà en ligne ne se met pas à jour.') }}</p>
        @endif
    </section>

    <section class="bloc mt-5 max-w-2xl bg-white" aria-labelledby="titre-affiche" data-affiche="{{ json_encode($poster, JSON_UNESCAPED_UNICODE) }}" data-nom-affiche="{{ $product->slug }}-affiche" data-photo-principale="{{ $photos ? route('staff.product.share.photo', [$product->id, $photos[array_key_first($photos)]->id]) : '' }}">
        <h2 id="titre-affiche" class="font-bold">{{ __('3. L’affiche prête') }}</h2>
        <p class="mt-1 text-sm text-neutral-600">{{ __('Une seule image avec la photo, le nom et les prix. Elle suit les cases de l’étape 1, pas les retouches faites au texte.') }}</p>
        <noscript><p class="mt-2 text-sm font-semibold text-epice">{{ __('L’affiche a besoin de JavaScript pour être dessinée.') }}</p></noscript>

        <fieldset class="mt-3">
            <legend class="text-sm font-semibold">{{ __('Format') }}</legend>
            <div class="mt-1 flex flex-wrap gap-x-5 gap-y-2 text-sm">
                <label class="flex items-center gap-2"><input type="radio" name="format-affiche" value="publication" checked class="size-4 accent-vert"> {{ __('Publication (Facebook, Instagram)') }}</label>
                <label class="flex items-center gap-2"><input type="radio" name="format-affiche" value="statut" class="size-4 accent-vert"> {{ __('Statut et story (WhatsApp, TikTok)') }}</label>
            </div>
        </fieldset>

        @if (count($photos) > 1)
            <label class="mt-3 block text-sm font-semibold" for="affiche-photo">{{ __('Photo de l’affiche') }}</label>
            <select id="affiche-photo" class="saisie">
                @foreach ($photos as $photo)
                    <option value="{{ route('staff.product.share.photo', [$product->id, $photo->id]) }}">{{ __('Photo') }} {{ $loop->iteration }}</option>
                @endforeach
            </select>
        @endif

        <canvas id="affiche" role="img" aria-label="{{ __('Aperçu de l’affiche de :nom', ['nom' => $product->name]) }}" width="1080" height="1350" class="mx-auto mt-3 h-auto w-full max-w-xs rounded-lg border border-neutral-200"></canvas>
        <p role="status" class="mt-2 text-sm text-neutral-600" data-affiche-etat></p>

        <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" checked class="size-4 accent-vert" data-affiche-joindre> {{ __('Joindre l’affiche à l’étape 5') }}</label>
            <button type="button" class="bouton-secondaire" data-affiche-telecharger disabled>{{ __('Télécharger l’affiche') }}</button>
        </div>
    </section>

    <section class="bloc mt-5 max-w-2xl bg-white" aria-labelledby="titre-photos">
        <h2 id="titre-photos" class="font-bold">{{ __('4. Les photos seules (facultatif)') }}</h2>
        <p class="mt-1 text-sm text-neutral-600">{{ __('Cochez-les pour les envoyer en plus de l’affiche.') }}</p>
        @if ($photos)
            <ul class="mt-3 grid grid-cols-3 gap-3 sm:grid-cols-4">
                @foreach ($photos as $photo)
                    <li class="text-xs">
                        <label class="block">
                            <img src="{{ \App\Domain\Catalog\ProductPhotos::urls($photo->path)['thumb'] }}" alt="{{ __('Photo') }} {{ $loop->iteration }}" loading="lazy" class="aspect-square w-full rounded-lg bg-neutral-100 object-contain">
                            <span class="mt-1 flex items-center gap-1">
                                <input type="checkbox" class="size-4 accent-vert" data-photo="{{ route('staff.product.share.photo', [$product->id, $photo->id]) }}" data-nom="{{ $product->slug }}-{{ $loop->iteration }}.jpg">
                                {{ __('Photo') }} {{ $loop->iteration }}
                            </span>
                        </label>
                        <a href="{{ route('staff.product.share.photo', [$product->id, $photo->id]) }}" class="underline">{{ __('Télécharger') }}<span class="sr-only"> {{ __('la photo :n', ['n' => $loop->iteration]) }}</span></a>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="mt-2 text-sm text-neutral-600">{{ __('Ce produit n’a pas de photo.') }} <a href="{{ route('staff.product', $product->id) }}" class="underline">{{ __('En ajouter') }}</a></p>
        @endif
    </section>

    <section class="mt-5 max-w-2xl" aria-labelledby="titre-reseau">
        <h2 id="titre-reseau" class="font-bold">{{ __('5. Où publier ?') }}</h2>
        <p role="status" class="mt-1 text-sm font-semibold text-vert" data-message></p>
        <div class="mt-2 space-y-2">
            @foreach ($reseaux as $cle => [$nom, $site, $conseil])
                <details name="reseau" class="bloc bg-white">
                    <summary class="cursor-pointer font-semibold text-vert">{{ $nom }}</summary>
                    <p class="mt-2 text-sm text-neutral-600">{{ $conseil }}</p>

                    {{-- Affiché seulement si l'appareil sait transmettre des images à une application (surtout les téléphones). --}}
                    <div class="mt-3" data-partage-direct hidden>
                        <button type="button" class="bouton-principal" data-partager="{{ $nom }}">{{ __('Envoyer les images et le texte') }}</button>
                        <p class="mt-1 text-xs text-neutral-600">{{ __('La liste des applications de votre appareil s’ouvre : choisissez :reseau. Le texte est aussi copié : s’il n’apparaît pas, collez-le.', ['reseau' => $nom]) }}</p>
                    </div>

                    <p class="mt-3 text-sm font-semibold" data-titre-secours>{{ __('Sur cet appareil :') }}</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @if ($cle === 'whatsapp')
                            <a href="https://wa.me/?text={{ rawurlencode($text) }}" target="_blank" rel="noopener noreferrer" class="bouton-secondaire" data-whatsapp>{{ __('Envoyer le texte seul sur WhatsApp') }}</a>
                        @endif
                        <button type="button" class="bouton-secondaire" data-telecharger>{{ __('Télécharger les images choisies') }}</button>
                        <button type="button" class="bouton-secondaire" data-copier>{{ __('Copier le texte') }}</button>
                        @if ($site)
                            <a href="{{ $site }}" target="_blank" rel="noopener noreferrer" class="bouton-secondaire">{{ __('Ouvrir :reseau', ['reseau' => $nom]) }}</a>
                        @endif
                    </div>
                </details>
            @endforeach
        </div>
    </section>

    @vite(['resources/js/partage.js'])
</x-equipe>
