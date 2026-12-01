<x-mise-en-page :titre="__('Mon panier')">
    <div class="conteneur" data-page-panier data-devis="{{ route('cart.quote', [], false) }}">
        <h1 class="pt-6 text-2xl font-bold">{{ __('Mon panier') }}</h1>
        <noscript><p class="mt-4 rounded-xl bg-creme p-4">{{ __('Le panier a besoin de JavaScript.') }}</p></noscript>
        <p data-erreur role="alert" class="mt-4 rounded-xl bg-red-50 p-4 text-sm font-semibold text-epice" hidden></p>

        <div data-vide class="mt-6 rounded-xl border border-dashed border-neutral-300 p-10 text-center" hidden>
            <p class="font-semibold">{{ __('Votre panier est vide.') }}</p>
            <a href="{{ route('search') }}" class="bouton-principal mt-4">{{ __('Voir les produits') }}</a>
        </div>

        <div data-contenu class="mt-4 gap-8 lg:grid lg:grid-cols-3" hidden>
            <div class="lg:col-span-2">
                <ul data-lignes class="divide-y divide-neutral-200"></ul>
                <button type="button" data-vider class="mt-2 text-sm text-neutral-600 underline">{{ __('Vider le panier') }}</button>
            </div>
            <aside class="mt-6 lg:mt-0">
                <div class="space-y-3 rounded-2xl border border-neutral-200 p-5 shadow-sm lg:sticky lg:top-36">
                    <h2 class="font-bold">{{ __('Récapitulatif') }}</h2>
                    <p class="flex justify-between text-sm"><span>{{ __('Sous-total') }} · <span data-nombre>0</span> {{ __('article(s)') }}</span><strong data-sous-total></strong></p>
                    <p data-economie class="flex justify-between text-sm text-vert" hidden><span>{{ __('Économie grâce au gros') }}</span><strong></strong></p>
                    <p class="text-xs text-neutral-600">{{ __('Les frais de livraison s’ajoutent à l’étape suivante.') }}</p>
                    <a data-commander href="{{ route('checkout') }}" class="bouton-principal w-full aria-disabled:pointer-events-none aria-disabled:opacity-50">{{ __('Passer à la livraison') }}</a>
                    <p data-bloque class="text-xs font-semibold text-epice" hidden>{{ __('Corrigez les articles signalés pour continuer.') }}</p>
                    <p class="text-center text-sm"><a href="{{ route('guide') }}" class="text-vert underline">{{ __('Première commande ? Voir comment acheter') }}</a></p>
                </div>
            </aside>
        </div>

        <template data-modele-ligne><x-ligne-panier :modifiable="true"/></template>
    </div>
</x-mise-en-page>
