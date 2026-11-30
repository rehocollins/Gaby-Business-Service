@php
    $id = (int) $category->id;
    $parent = $category->parent_id === null ? null : (int) $category->parent_id;
    $branche = $tree->branch($id);
    $lignes = $tree->flat();
    $enfants = $tree->childrenOf($id);
    $hauteurEnfants = $enfants ? max(array_map(fn (int $e) => $tree->height($e), $enfants)) : 0;
    // Destinations possibles seulement : hors de la branche, et sans dépasser trois niveaux.
    $parentes = array_filter($lignes, fn (array $l) => ! in_array($l['id'], $branche, true) && $tree->fits($tree->height($id), $l['id']));
    $pourProduits = array_filter($lignes, fn (array $l) => ! in_array($l['id'], $branche, true));
    $pourEnfants = array_filter($lignes, fn (array $l) => ! in_array($l['id'], $branche, true) && $tree->fits($hauteurEnfants, $l['id']));
@endphp

<x-equipe titre="Catégorie : {{ $category->name }}">
    <p class="mt-1 text-sm text-neutral-600">{{ $tree->path($id) }}</p>

    <form method="post" action="{{ route('staff.category.update', $id) }}" class="bloc mt-5 max-w-xl space-y-3 bg-white">
        @csrf
        @method('PUT')
        <h2 class="font-bold">Modifier</h2>
        <label class="block text-sm font-semibold">Nom
            <input name="name" required maxlength="120" value="{{ old('name', $category->name) }}" class="saisie">
        </label>
        <p class="text-xs text-neutral-600">Renommer ne change pas l’adresse de la page : les liens déjà partagés fonctionnent.</p>
        <label class="block text-sm font-semibold">Placée dans
            <select name="parent_id" class="saisie">
                <option value="">Aucune (premier niveau)</option>
                @foreach ($parentes as $ligne)
                    <option value="{{ $ligne['id'] }}" @selected($parent === $ligne['id'])>{{ $ligne['path'] }}</option>
                @endforeach
            </select>
        </label>
        <label class="block text-sm font-semibold">Position parmi les voisines (la plus petite d’abord)
            <input name="position" inputmode="numeric" value="{{ old('position', $category->position) }}" class="saisie">
        </label>
        <button class="bouton-principal">Enregistrer</button>
    </form>

    <section class="bloc mt-6 max-w-xl bg-white" aria-labelledby="titre-image">
        <h2 id="titre-image" class="font-bold">Image de la catégorie</h2>
        <p class="mt-1 text-sm text-neutral-600">Elle apparaît en bannière sur l’accueil et en haut de la page de la catégorie. La boutique ne montre que les catégories ayant au moins un produit publié.</p>
        @if ($category->image_path)
            <img src="{{ \App\Domain\Catalog\ProductPhotos::urls($category->image_path)['thumb'] }}" alt="Image actuelle de {{ $category->name }}" class="mt-3 aspect-[3/1] w-full rounded-xl bg-neutral-100 object-cover">
            <form method="post" action="{{ route('staff.category.image.destroy', $id) }}" class="mt-2">
                @csrf
                @method('DELETE')
                <button class="text-sm text-epice underline">Retirer l’image</button>
            </form>
        @endif
        <form method="post" action="{{ route('staff.category.image', $id) }}" enctype="multipart/form-data" class="mt-3">
            @csrf
            <label class="block text-sm font-semibold">{{ $category->image_path ? 'Remplacer l’image' : 'Ajouter une image' }}
                <input type="file" name="image" required accept="image/jpeg,image/png,image/webp" class="saisie">
            </label>
            <button class="bouton-principal mt-3">Envoyer l’image</button>
        </form>
        <p class="mt-2 text-xs text-neutral-600">Choisissez de préférence une image <strong>en largeur</strong> (par exemple 1600 × 600), avec le sujet au centre : les bords sont rognés selon l’écran. Le nom de la catégorie est écrit par-dessus, en bas à gauche. JPEG, PNG ou WebP, 10 Mo au plus. N’envoyez que des images dont vous détenez les droits.</p>
    </section>

    <form method="post" action="{{ route('staff.category.destroy', $id) }}" class="bloc mt-6 max-w-xl space-y-3 border-epice bg-white">
        @csrf
        @method('DELETE')
        <h2 class="font-bold text-epice">Supprimer</h2>
        <p class="text-sm">Contient directement : <strong>{{ count($enfants) }}</strong> sous-catégorie(s) et <strong>{{ $productsToMove }}</strong> produit(s), produits masqués compris. <strong>Aucun produit ni aucune sous-catégorie ne sera supprimé.</strong></p>

        @if ($productsToMove > 0)
            <label class="block text-sm font-semibold">Catégorie qui remplace celle-ci pour les produits
                <select name="products_to" class="saisie">
                    <option value="">Choisir…</option>
                    @foreach ($pourProduits as $ligne)
                        <option value="{{ $ligne['id'] }}" @selected($parent === $ligne['id'])>{{ $ligne['path'] }}</option>
                    @endforeach
                </select>
            </label>
            @if (! $pourProduits)
                <p class="text-sm font-semibold text-epice">Créez d’abord une autre catégorie pour recevoir les produits.</p>
            @endif
        @endif
        @if ($enfants)
            <label class="block text-sm font-semibold">Nouvel emplacement des sous-catégories
                <select name="children_to" class="saisie">
                    <option value="" @selected($parent === null)>Premier niveau</option>
                    @foreach ($pourEnfants as $ligne)
                        <option value="{{ $ligne['id'] }}" @selected($parent === $ligne['id'])>{{ $ligne['path'] }}</option>
                    @endforeach
                </select>
            </label>
        @endif

        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" name="confirm" value="1" class="mt-1">
            <span>Je confirme la suppression définitive de « {{ $category->name }} ».</span>
        </label>
        <button class="bouton-secondaire !border-epice !text-epice">Supprimer la catégorie</button>
    </form>
</x-equipe>
