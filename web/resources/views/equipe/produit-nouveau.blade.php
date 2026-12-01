<x-equipe :titre="__('Nouveau produit')">
    <form method="post" action="{{ route('staff.products.store') }}" class="mt-5 max-w-2xl space-y-6">
        @csrf
        <section class="bloc space-y-4 bg-white">
            <h2 class="font-bold">{{ __('1. La fiche') }}</h2>
            @include('equipe._fiche', ['valeurs' => null, 'categories' => []])
        </section>

        <section class="bloc space-y-3 bg-white">
            <h2 class="font-bold">{{ __('2. Les choix proposés au client') }} <span class="font-normal text-neutral-500">{{ __('(facultatif)') }}</span></h2>
            <p class="text-sm text-neutral-600">{{ __('Exemple : nom « Poids », valeurs « 100 g, 250 g, 500 g ». Une variante est créée pour chaque combinaison. Sans choix, le produit a une seule variante.') }} <strong>{{ __('Les choix ne pourront pas encore être modifiés après la création.') }}</strong></p>
            @for ($i = 0; $i < \App\Domain\Catalog\ManageProduct::MAX_OPTIONS; $i++)
                <div class="grid gap-2 sm:grid-cols-3">
                    <label class="text-sm font-semibold">{{ __('Nom du choix :n', ['n' => $i + 1]) }}
                        <input name="options[{{ $i }}][name]" maxlength="60" value="{{ old("options.$i.name") }}" class="saisie">
                    </label>
                    <label class="text-sm font-semibold sm:col-span-2">{{ __('Valeurs, séparées par des virgules') }}
                        <input name="options[{{ $i }}][values]" maxlength="1200" value="{{ old("options.$i.values") }}" class="saisie">
                    </label>
                </div>
            @endfor
        </section>

        <section class="bloc space-y-3 bg-white">
            <h2 class="font-bold">{{ __('3. Les prix de départ, en FCFA') }}</h2>
            <p class="text-sm text-neutral-600">{{ __('Appliqués à toutes les variantes. Vous pourrez ensuite les changer une par une.') }}</p>
            <div class="grid gap-3 sm:grid-cols-3">
                <label class="text-sm font-semibold">{{ __('Prix de détail') }}
                    <input name="price" required inputmode="numeric" value="{{ old('price') }}" class="saisie">
                </label>
                <label class="text-sm font-semibold">{{ __('Prix de gros') }} <span class="font-normal text-neutral-500">{{ __('(facultatif)') }}</span>
                    <input name="wholesale_price" inputmode="numeric" value="{{ old('wholesale_price') }}" class="saisie">
                </label>
                <label class="text-sm font-semibold">{{ __('À partir de (unités)') }}
                    <input name="min_wholesale_qty" inputmode="numeric" value="{{ old('min_wholesale_qty') }}" class="saisie">
                </label>
            </div>
        </section>

        <button class="bouton-principal">{{ __('Créer le produit (non publié)') }}</button>
    </form>
</x-equipe>
