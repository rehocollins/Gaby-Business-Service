<x-mise-en-page :titre="__('Comment acheter')">
    <div class="conteneur py-6">
        <h1 class="text-2xl font-bold text-vert">{{ __('Comment acheter') }}</h1>
        <p class="mt-2 max-w-2xl"><strong>{{ __('Aucun compte n’est nécessaire pour commander.') }}</strong> {{ __('Regardez la vidéo, téléchargez le guide, ou lisez les étapes ci-dessous.') }}</p>

        @if (app()->getLocale() !== 'fr')
            <p class="mt-3 rounded-xl bg-creme p-3 text-sm font-semibold">{{ __('La vidéo et le PDF sont en français. Les étapes ci-dessous sont traduites.') }}</p>
        @endif
        <div class="mt-6 grid gap-8 lg:grid-cols-[20rem_1fr] lg:items-start">
            <section aria-labelledby="titre-video">
                <h2 id="titre-video" class="text-lg font-bold">{{ __('La vidéo') }} <span class="text-sm font-normal text-neutral-600">{{ __('(1 minute, sans son)') }}</span></h2>
                {{-- « preload=none » : rien n’est téléchargé tant que le client ne lance pas la lecture. --}}
                <video controls playsinline preload="none" width="720" height="1280" poster="/guide/guide-achat-affiche.jpg" aria-describedby="titre-etapes" class="mx-auto mt-3 h-auto w-full max-w-xs rounded-2xl border border-neutral-200 bg-creme">
                    <source src="{{ route('guide.video', [], false) }}" type="video/mp4">
                    {{ __('Votre navigateur ne peut pas lire cette vidéo : utilisez le lien de téléchargement.') }}
                </video>
                <p class="mt-3 grid gap-2">
                    <a href="/guide/guide-achat.pdf" download="Gaby-comment-acheter.pdf" class="bouton-principal w-full">{{ __('Télécharger le guide PDF') }} ({{ $poids['pdf'] }})</a>
                    <a href="{{ route('guide.video', [], false) }}" download="Gaby-comment-acheter.mp4" class="bouton-secondaire w-full">{{ __('Télécharger la vidéo') }} ({{ $poids['mp4'] }})</a>
                </p>
            </section>

            <section aria-labelledby="titre-etapes">
                <h2 id="titre-etapes" class="text-lg font-bold">{{ __('Les étapes') }}</h2>
                <ol class="mt-3 space-y-3">
                    @foreach ($etapes as $etape)
                        <li class="flex gap-3 rounded-2xl border border-neutral-200 p-4">
                            <span aria-hidden="true" class="grid size-8 shrink-0 place-items-center rounded-full bg-vert text-sm font-bold text-white">{{ $loop->iteration }}</span>
                            <div class="min-w-0">
                                <h3 class="font-bold">{{ __($etape['titre']) }}</h3>
                                <p class="mt-1 text-sm text-neutral-700">{{ __($etape['texte']) }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
                <p class="mt-4 rounded-xl bg-creme p-3 text-sm font-semibold">{{ __('Ne communiquez jamais votre code secret Mobile Money.') }}</p>
                <p class="mt-2 text-sm text-neutral-600">{{ __('Les images de la vidéo et du PDF sont des exemples : les prix, les zones et les frais affichés dans la boutique font foi.') }}</p>
                <a href="{{ route('search') }}" class="bouton-principal mt-4">{{ __('Voir les produits') }}</a>
            </section>
        </div>
    </div>
</x-mise-en-page>
