@php use App\Domain\Catalog\ImportProducts; @endphp

<x-equipe :titre="__('Importer des produits')">
    <p class="mt-1 text-sm"><a href="{{ route('staff.products') }}" class="underline">← {{ __('Produits') }}</a></p>
    <ol class="mt-3 max-w-2xl list-decimal space-y-1 pl-5 text-sm">
        <li><a href="{{ route('staff.import.template') }}" class="font-semibold text-vert underline">{{ __('Télécharger le modèle (CSV)') }}</a></li>
        <li>{{ __('Une ligne par variante. La référence produit est la même pour les variantes d’un produit ; chaque SKU est unique. Les catégories doivent déjà exister (séparées par « | », la première est la principale).') }}</li>
        <li>{{ __('Envoyez le fichier, lisez l’aperçu, puis confirmez. Les photos s’ajoutent ensuite.') }}</li>
    </ol>
    <p class="mt-2 max-w-2xl text-xs text-neutral-600">{{ __('Pour un SKU déjà connu, les textes et les prix sont mis à jour ; le stock est ignoré. :n lignes au plus.', ['n' => ImportProducts::MAX_ROWS]) }}</p>

    <form method="post" action="{{ route('staff.import.send') }}" enctype="multipart/form-data" class="bloc mt-4 max-w-2xl space-y-3 bg-white">
        @csrf
        <label class="block text-sm font-semibold">{{ __('Fichier CSV') }}<input type="file" name="fichier" accept=".csv,text/csv" class="saisie" required></label>
        <button class="bouton-secondaire">{{ __('Voir l’aperçu') }}</button>
    </form>

    @if ($result !== null)
        <section class="bloc mt-5 max-w-2xl border-2 {{ $applied ? 'border-vert' : 'border-or' }} bg-white" aria-labelledby="titre-resultat">
            <h2 id="titre-resultat" class="font-bold">{{ $applied ? __('Résultat de l’import') : __('Aperçu (rien n’est encore enregistré)') }}</h2>
            <p class="text-xs text-neutral-600 break-all">{{ $import->filename }} · {{ __(':n lignes lues', ['n' => $result['lines']]) }}</p>
            <ul class="mt-2 text-sm">
                <li>{{ __('Nouveaux produits : :n', ['n' => $result['products']]) }}</li>
                <li>{{ __('Variantes créées : :n', ['n' => $result['variants']]) }}</li>
                <li>{{ __('Variantes mises à jour : :n', ['n' => $result['updated']]) }}</li>
                <li class="{{ $result['errors'] ? 'font-bold text-epice' : '' }}">{{ __('Lignes refusées : :n', ['n' => count($result['errors'])]) }}</li>
            </ul>
            @if ($result['incomplete'])
                <p class="mt-2 text-sm font-semibold text-epice">{{ __('Produits incomplets (certaines variantes refusées) : :liste', ['liste' => implode(', ', $result['incomplete'])]) }}</p>
            @endif
            @if ($result['errors'])
                <ul class="mt-2 space-y-1 text-sm">
                    @foreach (array_slice($result['errors'], 0, 50, true) as $ligne => $motif)
                        <li>{{ __('Ligne :n', ['n' => $ligne]) }} : {{ $motif }}</li>
                    @endforeach
                </ul>
                <a href="{{ route('staff.import.errors', $import->id) }}" class="bouton-secondaire mt-3">{{ __('Télécharger les lignes à corriger') }}</a>
            @endif
            @if (! $applied && $result['products'] + $result['variants'] + $result['updated'] > 0)
                <form method="post" action="{{ route('staff.import.confirm', $import->id) }}" class="mt-3">
                    @csrf
                    <button class="bouton-principal w-full">{{ __('Importer les lignes valides') }}</button>
                </form>
            @endif
        </section>
    @endif
</x-equipe>
