@php
    $envoyeVariantes = old('form') === 'variantes';
    $envoyeCaracteristiques = old('form') === 'caracteristiques';
    $lignes = $envoyeCaracteristiques
        ? array_values((array) old('attributes'))
        : array_map(fn (object $a) => ['name' => $a->name, 'value' => $a->value, 'highlighted' => $a->highlighted], $attributes);
    $lignes = array_merge($lignes, array_fill(0, 3, ['name' => '', 'value' => '', 'highlighted' => false]));
@endphp

<x-equipe titre="{{ $product->name }}">
    <section class="bloc mt-4 flex flex-wrap items-center justify-between gap-3 bg-white" aria-label="Publication">
        <p class="text-sm">
            <strong>{{ $product->published ? 'Publié' : 'Non publié' }}</strong> :
            {{ $product->published ? 'les clients voient ce produit.' : 'les clients ne voient pas ce produit.' }}
            @if ($product->published)
                <a href="{{ route('product', $product->slug) }}" class="underline">Voir la fiche</a>
            @endif
        </p>
        <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('staff.product.share', $product->id) }}" class="bouton-secondaire">Partager</a>
        <form method="post" action="{{ route('staff.product.publish', $product->id) }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="published" value="{{ $product->published ? 0 : 1 }}">
            <button class="{{ $product->published ? 'bouton-secondaire' : 'bouton-principal' }}">{{ $product->published ? 'Dépublier' : 'Publier' }}</button>
        </form>
        </div>
    </section>

    @include('equipe._photos')

    <form method="post" action="{{ route('staff.product.variants', $product->id) }}" class="bloc mt-5 bg-white">
        @csrf
        @method('PUT')
        <input type="hidden" name="form" value="variantes">
        <h2 class="font-bold">Prix et variantes <span class="font-normal text-neutral-500">(FCFA)</span></h2>
        @if ($options)
            <p class="text-sm text-neutral-600">
                @foreach ($options as $nom => $valeurs)
                    <span class="mr-3">{{ $nom }} : {{ implode(', ', $valeurs) }}</span>
                @endforeach
            </p>
        @endif

        @foreach ($variants as $v)
            @php
                $champ = fn (string $nom, mixed $enregistre) => $envoyeVariantes ? old("variants.$v->id.$nom") : $enregistre;
                $active = $envoyeVariantes ? (bool) old("variants.$v->id.active") : (bool) $v->active;
            @endphp
            <fieldset class="mt-4 rounded-xl border border-neutral-200 p-3">
                <legend class="px-1 text-sm font-bold">{{ $v->label }}</legend>
                <div class="grid grid-cols-2 gap-3 md:grid-cols-5">
                    <label class="text-xs font-semibold">Prix de détail
                        <input name="variants[{{ $v->id }}][price]" required inputmode="numeric" value="{{ $champ('price', $v->price) }}" class="saisie">
                    </label>
                    <label class="text-xs font-semibold">Prix de gros
                        <input name="variants[{{ $v->id }}][wholesale_price]" inputmode="numeric" value="{{ $champ('wholesale_price', $v->wholesale_price) }}" class="saisie">
                    </label>
                    <label class="text-xs font-semibold">Gros à partir de
                        <input name="variants[{{ $v->id }}][min_wholesale_qty]" inputmode="numeric" value="{{ $champ('min_wholesale_qty', $v->min_wholesale_qty) }}" class="saisie">
                    </label>
                    <label class="text-xs font-semibold">Alerte à partir de
                        <input name="variants[{{ $v->id }}][low_stock_threshold]" inputmode="numeric" value="{{ $champ('low_stock_threshold', $v->low_stock_threshold) }}" class="saisie">
                    </label>
                    <label class="col-span-2 text-xs font-semibold md:col-span-1">Référence (SKU)
                        <input name="variants[{{ $v->id }}][sku]" maxlength="64" value="{{ $champ('sku', $v->sku) }}" class="saisie">
                    </label>
                </div>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="variants[{{ $v->id }}][active]" value="1" @checked($active)>
                        Proposée à la vente
                    </label>
                    <span>Stock : <strong>{{ $v->stock }}</strong> · <a href="{{ route('staff.variant', $v->id) }}" class="font-semibold text-vert underline">Modifier le stock<span class="sr-only"> de {{ $v->label }}</span></a></span>
                </div>
            </fieldset>
        @endforeach

        <p class="mt-3 text-xs text-neutral-600">Un changement de prix ne modifie pas les commandes déjà passées.</p>
        <button class="bouton-principal mt-3">Enregistrer les prix</button>
    </form>

    <form method="post" action="{{ route('staff.product.update', $product->id) }}" class="bloc mt-5 max-w-2xl space-y-4 bg-white">
        @csrf
        @method('PUT')
        <h2 class="font-bold">La fiche</h2>
        @include('equipe._fiche', ['valeurs' => $product])
        <button class="bouton-principal">Enregistrer la fiche</button>
    </form>

    <form method="post" action="{{ route('staff.product.attributes', $product->id) }}" class="bloc mt-5 max-w-2xl bg-white">
        @csrf
        @method('PUT')
        <input type="hidden" name="form" value="caracteristiques">
        <h2 class="font-bold">Caractéristiques</h2>
        <p class="text-sm text-neutral-600">Six caractéristiques clés au maximum. Pour en retirer une, videz son nom et sa valeur. Enregistrez pour obtenir de nouvelles lignes vides.</p>
        @foreach ($lignes as $i => $ligne)
            <div class="mt-3 grid gap-2 sm:grid-cols-[1fr_1.5fr_auto] sm:items-end">
                <label class="text-xs font-semibold">Nom
                    <input name="attributes[{{ $i }}][name]" maxlength="80" value="{{ $ligne['name'] ?? '' }}" class="saisie">
                </label>
                <label class="text-xs font-semibold">Valeur
                    <input name="attributes[{{ $i }}][value]" maxlength="255" value="{{ $ligne['value'] ?? '' }}" class="saisie">
                </label>
                <label class="flex items-center gap-2 pb-3 text-xs">
                    <input type="checkbox" name="attributes[{{ $i }}][highlighted]" value="1" @checked(! empty($ligne['highlighted']))>
                    clé
                </label>
            </div>
        @endforeach
        <button class="bouton-principal mt-3">Enregistrer les caractéristiques</button>
    </form>
</x-equipe>
