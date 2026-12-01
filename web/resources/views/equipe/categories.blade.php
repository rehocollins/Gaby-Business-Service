<x-equipe :titre="__('Catégories')">
    <div class="mt-5 grid items-start gap-6 lg:grid-cols-3">
        <section class="bloc bg-white lg:col-span-2" aria-labelledby="titre-arbre">
            <h2 id="titre-arbre" class="font-bold">{{ __('Rayons de la boutique') }}</h2>
            @php $lignes = $tree->flat(); @endphp
            @forelse ($lignes as $ligne)
                <div class="flex items-center justify-between gap-3 border-b border-neutral-100 py-2 text-sm" style="padding-left: {{ ($ligne['level'] - 1) * 1.25 }}rem">
                    <span class="flex min-w-0 items-center gap-2">
                        @if ($image = $tree->get($ligne['id'])->image_path)
                            <img src="{{ \App\Domain\Catalog\ProductPhotos::urls($image)['thumb'] }}" alt="" loading="lazy" class="h-8 w-14 shrink-0 rounded object-cover">
                        @endif
                    <span>
                        <span class="{{ $ligne['level'] === 1 ? 'font-semibold' : '' }}">{{ $ligne['name'] }}</span>
                        <span class="text-neutral-500">· {{ __(':n produit(s) placé(s) ici', ['n' => $counts[$ligne['id']] ?? 0]) }}</span>
                    </span>
                    </span>
                    <a href="{{ route('staff.category', $ligne['id']) }}" class="shrink-0 font-semibold text-vert underline">{{ __('Modifier') }}<span class="sr-only"> {{ $ligne['name'] }}</span></a>
                </div>
            @empty
                <p class="mt-2 text-sm text-neutral-600">{{ __('Aucune catégorie. Créez la première pour pouvoir ajouter des produits.') }}</p>
            @endforelse
        </section>

        <form method="post" action="{{ route('staff.categories.store') }}" class="bloc space-y-3 bg-white">
            @csrf
            <h2 class="font-bold">{{ __('Nouvelle catégorie') }}</h2>
            <label class="block text-sm font-semibold">{{ __('Nom') }}
                <input name="name" required maxlength="120" value="{{ old('name') }}" class="saisie">
            </label>
            <label class="block text-sm font-semibold">{{ __('Placée dans') }}
                <select name="parent_id" class="saisie">
                    <option value="">{{ __('Aucune (premier niveau)') }}</option>
                    @foreach ($lignes as $ligne)
                        @if ($ligne['level'] < \App\Domain\Catalog\CategoryTree::MAX_LEVELS)
                            <option value="{{ $ligne['id'] }}" @selected(old('parent_id') == $ligne['id'])>{{ $ligne['path'] }}</option>
                        @endif
                    @endforeach
                </select>
            </label>
            <button class="bouton-principal w-full">{{ __('Créer la catégorie') }}</button>
            <p class="text-xs text-neutral-600">{{ __('Les sous-catégories sont facultatives. Trois niveaux au maximum. Une catégorie sans produit publié reste masquée aux clients.') }}</p>
        </form>
    </div>
</x-equipe>
