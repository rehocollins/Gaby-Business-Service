<x-mise-en-page titre="Mes favoris">
    <div class="conteneur py-8">
        <h1 class="text-2xl font-bold text-vert">Mes favoris</h1>

        @if (session('favori'))
            <p role="status" class="mt-3 rounded-xl bg-creme p-3 text-sm font-semibold text-vert">{{ session('favori') }}</p>
        @endif

        @if (! $products && ! $unavailable)
            <p class="mt-4 text-sm text-neutral-600">Aucun favori pour l’instant. Touchez le cœur sur la fiche d’un article pour le retrouver ici.</p>
            <a href="{{ route('home') }}" class="bouton-principal mt-4">Voir la boutique</a>
        @else
            <ul class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
                @foreach ($products as $produit)
                    <li class="flex flex-col">
                        <x-carte-produit :produit="$produit" class="flex-1"/>
                        <form method="post" action="{{ route('favorites.destroy', $produit['id']) }}" class="mt-2">
                            @csrf
                            @method('DELETE')
                            <button class="bouton-secondaire w-full !py-2 !text-xs">Retirer<span class="sr-only"> {{ $produit['name'] }}</span></button>
                        </form>
                    </li>
                @endforeach
                @foreach ($unavailable as $id)
                    <li class="flex flex-col rounded-xl border border-dashed border-neutral-300 p-3">
                        <p class="flex-1 text-sm text-neutral-600">Produit indisponible</p>
                        <form method="post" action="{{ route('favorites.destroy', $id) }}" class="mt-2">
                            @csrf
                            @method('DELETE')
                            <button class="bouton-secondaire w-full !py-2 !text-xs">Retirer</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-mise-en-page>
