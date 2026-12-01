{{-- Champs communs à la création et à la modification. $valeurs : fiche enregistrée, ou null. --}}
@php
    $envoye = old('form') === 'fiche';
    $cochees = $envoye ? array_map('intval', (array) old('categories')) : ($categories ?? []);
    $principale = (int) ($envoye ? old('primary') : ($valeurs->primary_category_id ?? 0));
    $enAvant = $envoye ? (bool) old('featured') : (bool) ($valeurs->featured ?? false);
@endphp

<input type="hidden" name="form" value="fiche">

<label class="block text-sm font-semibold">{{ __('Nom du produit') }}
    <input name="name" required maxlength="255" value="{{ $envoye ? old('name') : ($valeurs->name ?? '') }}" class="saisie">
</label>

<label class="block text-sm font-semibold">{{ __('Description') }} <span class="font-normal text-neutral-500">{{ __('(facultatif)') }}</span>
    <textarea name="description" rows="4" maxlength="5000" class="saisie">{{ $envoye ? old('description') : ($valeurs->description ?? '') }}</textarea>
</label>

<label class="block text-sm font-semibold">{{ __('Mots-clés pour la recherche, séparés par des virgules') }} <span class="font-normal text-neutral-500">{{ __('(facultatif)') }}</span>
    <input name="keywords" maxlength="500" value="{{ $envoye ? old('keywords') : ($valeurs->keywords ?? '') }}" class="saisie">
</label>

<fieldset>
    <legend class="text-sm font-semibold">{{ __('Catégories') }}</legend>
    <p class="text-xs text-neutral-600">{{ __('Cochez toutes les catégories du produit. La « principale » donne le chemin affiché sur sa fiche ; sans choix, c’est la première cochée.') }}</p>
    <div class="mt-2 max-h-72 overflow-y-auto rounded-xl border border-neutral-200 p-2">
        @forelse ($tree->flat() as $ligne)
            <div class="flex items-center justify-between gap-3 py-1 text-sm" style="padding-left: {{ ($ligne['level'] - 1) * 1.25 }}rem">
                <label class="flex items-center gap-2">
                    <input type="checkbox" name="categories[]" value="{{ $ligne['id'] }}" @checked(in_array($ligne['id'], $cochees, true))>
                    {{ $ligne['name'] }}
                </label>
                <label class="flex shrink-0 items-center gap-1 text-xs text-neutral-600">
                    <input type="radio" name="primary" value="{{ $ligne['id'] }}" @checked($principale === $ligne['id'])>
                    {{ __('principale') }}<span class="sr-only"> : {{ $ligne['name'] }}</span>
                </label>
            </div>
        @empty
            <p class="text-sm text-epice">{{ __('Aucune catégorie :') }} <a href="{{ route('staff.categories') }}" class="underline">{{ __('créez-en une d’abord') }}</a>.</p>
        @endforelse
    </div>
</fieldset>

<label class="flex items-center gap-2 text-sm">
    <input type="checkbox" name="featured" value="1" @checked($enAvant)>
    {{ __('Mettre en avant sur l’accueil (« Notre sélection »)') }}
</label>
