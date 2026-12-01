<x-equipe :titre="__('Bannières de l’accueil')">
    <p class="mt-2 max-w-2xl text-sm text-neutral-600">{{ __('Les images en haut de l’accueil. Sans bannière à montrer, la section disparaît. Les produits mis en avant se choisissent sur leur fiche (case « Mis en avant »).') }}</p>

    <ul class="mt-4 max-w-2xl space-y-3">
        @forelse ($banners as $b)
            <li class="bloc bg-white text-sm">
                <img src="{{ $b->url }}" alt="{{ $b->alt }}" class="w-full rounded-lg">
                <p class="mt-2"><strong>{{ $b->title ?? $b->alt }}</strong> @unless ($b->active)<span class="font-semibold text-epice">({{ __('masquée') }})</span>@endunless</p>
                <p class="text-xs text-neutral-600">{{ __('Ordre :n', ['n' => $b->position]) }}@if ($b->link) · {{ $b->link }}@endif @if ($b->starts_on) · {{ __('Du') }} {{ date('d/m/Y', strtotime($b->starts_on)) }}@endif @if ($b->ends_on) · {{ __('Au') }} {{ date('d/m/Y', strtotime($b->ends_on)) }}@endif</p>
                <div class="mt-2 flex flex-wrap items-center gap-4">
                    <form method="post" action="{{ route('staff.banner.update', $b->id) }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="active" value="{{ $b->active ? '0' : '1' }}">
                        <button class="font-semibold text-vert underline">{{ $b->active ? __('Masquer') : __('Afficher') }}</button>
                    </form>
                    <form method="post" action="{{ route('staff.banner.destroy', $b->id) }}" class="flex flex-wrap items-center gap-2">
                        @csrf
                        @method('DELETE')
                        <label class="flex items-center gap-1 text-xs"><input type="checkbox" name="confirm" value="1" class="size-4 accent-vert"> {{ __('Oui, supprimer') }}</label>
                        <button class="font-semibold text-epice underline">{{ __('Supprimer') }}</button>
                    </form>
                </div>
            </li>
        @empty
            <li class="rounded-xl border border-dashed border-neutral-300 bg-white p-4 text-sm text-neutral-600">{{ __('Aucune bannière.') }}</li>
        @endforelse
    </ul>

    <form method="post" action="{{ route('staff.banners.store') }}" enctype="multipart/form-data" class="bloc mt-5 grid max-w-2xl gap-3 bg-white text-sm sm:grid-cols-2">
        @csrf
        <h2 class="font-bold sm:col-span-2">{{ __('Nouvelle bannière') }}</h2>
        <label class="font-semibold sm:col-span-2">{{ __('Image en largeur (JPEG, PNG ou WebP)') }}<input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="saisie font-normal" required></label>
        <label class="font-semibold sm:col-span-2">{{ __('Description de l’image (pour qui ne la voit pas)') }}<input name="alt" maxlength="150" value="{{ old('alt') }}" class="saisie font-normal" required></label>
        <label class="font-semibold">{{ __('Titre (facultatif)') }}<input name="title" maxlength="100" value="{{ old('title') }}" class="saisie font-normal"></label>
        <label class="font-semibold">{{ __('Page de la boutique à ouvrir (facultatif)') }}<input name="link" maxlength="255" placeholder="/recherche" value="{{ old('link') }}" class="saisie font-normal"></label>
        <label class="font-semibold">{{ __('Ordre') }}<input name="position" inputmode="numeric" value="{{ old('position', 0) }}" class="saisie font-normal"></label>
        <span></span>
        <label class="font-semibold">{{ __('Premier jour (facultatif)') }}<input type="date" name="starts_on" value="{{ old('starts_on') }}" class="saisie font-normal"></label>
        <label class="font-semibold">{{ __('Dernier jour (facultatif)') }}<input type="date" name="ends_on" value="{{ old('ends_on') }}" class="saisie font-normal"></label>
        <button class="bouton-principal sm:col-span-2">{{ __('Ajouter la bannière') }}</button>
    </form>
</x-equipe>
