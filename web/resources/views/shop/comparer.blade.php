@php
    use App\Support\Money;

    // Une ligne par critère ; une valeur absente affiche « — ».
    $ligne = fn (callable $valeur) => array_map(fn ($p) => $valeur($p) ?: '—', $produits);
    $prix = fn (array $p) => Money::fcfa(min(array_column($p['variants'], 'price'))).(min(array_column($p['variants'], 'price')) !== max(array_column($p['variants'], 'price')) ? ' – '.Money::fcfa(max(array_column($p['variants'], 'price'))) : '');
    $gros = function (array $p) {
        $v = collect($p['variants'])->filter(fn ($v) => $v['wholesale'] !== null)->sortBy('wholesale')->first();

        return $v === null ? null : __('Gros : dès :n à :prix', ['n' => $v['min'], 'prix' => Money::fcfa($v['wholesale'])]);
    };
    $criteres = [
        __('Prix à l’unité') => $ligne($prix),
        __('Prix de gros') => $ligne($gros),
        __('Disponibilité') => $ligne(fn ($p) => array_sum(array_column($p['variants'], 'stock')) > 0 ? __('En stock') : __('Rupture de stock')),
        __('Note') => $ligne(fn ($p) => $notes[$p['id']] ?? null),
    ];
    foreach (collect($produits)->flatMap(fn ($p) => array_keys($p['attributes']))->unique() as $nom) {
        $criteres[$nom] = $ligne(fn ($p) => $p['attributes'][$nom] ?? null);
    }
    $categories = count(array_unique(array_column($produits, 'primary_category_id')));
@endphp

<x-mise-en-page :titre="__('Comparer des produits')">
    <div class="conteneur py-6" data-page-comparer="{{ json_encode(array_column($produits, 'slug')) }}">
        <h1 class="text-2xl font-bold text-vert">{{ __('Comparer des produits') }}</h1>
        @if (count($produits) < 2)
            <p class="mt-4 rounded-xl border border-dashed border-neutral-300 p-6 text-sm">{{ __('Choisissez au moins deux produits : sur la fiche d’un produit, touchez « Comparer ».') }} <a href="{{ route('search') }}" class="text-vert underline">{{ __('Voir les produits') }}</a></p>
        @else
            @if ($categories > 1)
                <p class="mt-3 rounded-xl bg-creme p-3 text-sm font-semibold">{{ __('Ces produits sont de catégories différentes : certaines lignes ne se comparent pas.') }}</p>
            @endif
            <p class="mt-2 text-xs text-neutral-600 sm:hidden">{{ __('Faites défiler le tableau sur le côté.') }}</p>
            <div class="mt-3 overflow-x-auto" tabindex="0">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr>
                            <td class="w-24"></td>
                            @foreach ($produits as $p)
                                <th scope="col" class="min-w-36 border border-neutral-200 p-2 align-top">
                                    <a href="{{ route('product', $p['slug']) }}" class="block">
                                        <x-visuel :tint="$p['tint']" :image="$p['images'][0]['thumb'] ?? null" :alt="$p['name']" :decoratif="true"/>
                                        <span class="mt-1 block text-vert underline">{{ $p['name'] }}</span>
                                    </a>
                                    <button type="button" data-retirer-comparaison="{{ $p['slug'] }}" class="mt-1 text-xs font-semibold text-epice underline">{{ __('Retirer') }}</button>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($criteres as $nom => $valeurs)
                            @php $differe = count(array_unique($valeurs)) > 1; @endphp
                            <tr class="{{ $differe ? 'bg-creme' : '' }}">
                                <th scope="row" class="border border-neutral-200 p-2 text-left align-top font-normal text-neutral-600">{{ $nom }}@if ($differe)<span class="sr-only"> ({{ __('différent') }})</span>@endif</th>
                                @foreach ($valeurs as $valeur)<td class="border border-neutral-200 p-2 align-top font-semibold">{{ $valeur }}</td>@endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-xs text-neutral-600">{{ __('Les lignes colorées sont celles qui diffèrent.') }}</p>
        @endif
    </div>
</x-mise-en-page>
