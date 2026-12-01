@php
    $periodes = ['30' => __('30 derniers jours'), '90' => __('90 derniers jours'), 'tout' => __('Depuis le début')];
    $tris = ['livrees' => __('Unités livrées'), 'commandees' => __('Unités commandées'), 'favoris' => __('Favoris')];
@endphp

<x-equipe :titre="__('Produits les plus demandés')">
    @if (! $hasOrders)
        <p class="mt-3 rounded-xl border border-or bg-white p-3 text-sm">
            <strong>{{ __('Pas encore de commandes') }}</strong> {{ __('dans l’application : aucune commande n’a encore été enregistrée. Pour le moment, seuls les favoris donnent un indice. Les ventes faites en boutique ou sur WhatsApp ne sont pas comptées ici.') }}
        </p>
    @endif

    <form method="get" class="mt-4 flex flex-wrap items-end gap-3">
        <label class="text-sm font-semibold">{{ __('Période') }}
            <select name="periode" class="saisie">
                @foreach ($periodes as $valeur => $libelle)
                    <option value="{{ $valeur }}" @selected($period === (string) $valeur)>{{ $libelle }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm font-semibold">{{ __('Classer par') }}
            <select name="tri" class="saisie">
                @foreach ($tris as $valeur => $libelle)
                    <option value="{{ $valeur }}" @selected($sort === $valeur)>{{ $libelle }}</option>
                @endforeach
            </select>
        </label>
        <button class="bouton-secondaire !py-2.5">{{ __('Afficher') }}</button>
    </form>

    <ol class="mt-4 space-y-2" start="{{ $products->firstItem() ?? 1 }}">
        @forelse ($products as $product)
            <li class="bloc flex flex-wrap items-center justify-between gap-3 bg-white !p-3 text-sm">
                <span class="flex min-w-0 items-center gap-3">
                    <span class="w-6 shrink-0 text-right font-bold text-neutral-500">{{ $products->firstItem() + $loop->index }}</span>
                    <a href="{{ route('staff.product', $product->id) }}" class="font-semibold hover:underline">{{ $product->name }}</a>
                    @unless ($product->published)
                        <span class="rounded-full bg-neutral-200 px-2 py-1 text-xs font-semibold">{{ __('Non publié') }}</span>
                    @endunless
                </span>
                <dl class="flex gap-4 text-center">
                    @foreach (['livrees' => [__('Livrées'), $product->delivered], 'commandees' => [__('Commandées'), $product->ordered], 'favoris' => [__('Favoris'), $product->favorites]] as $cle => [$libelle, $nombre])
                        <div class="{{ $sort === $cle ? 'rounded-lg bg-creme px-2 py-1' : 'px-2 py-1' }}">
                            <dt class="text-xs text-neutral-600">{{ $libelle }}</dt>
                            <dd class="text-lg font-bold">{{ (int) $nombre }}</dd>
                        </div>
                    @endforeach
                </dl>
            </li>
        @empty
            <li class="bloc bg-white text-sm text-neutral-600">{{ __('Aucun produit à afficher.') }}</li>
        @endforelse
    </ol>
    <div class="mt-4">{{ $products->links() }}</div>

    <div class="mt-4 space-y-1 text-xs text-neutral-600">
        <p><strong>{{ __('Favoris :') }}</strong> {{ __('clients qui gardent le produit aujourd’hui, ajouté pendant la période. C’est un intérêt, pas un achat.') }}</p>
        <p><strong>{{ __('Commandées :') }}</strong> {{ __('unités des commandes passées pendant la période et non annulées.') }} <strong>{{ __('Livrées :') }}</strong> {{ __('parmi elles, celles déjà livrées ou retirées. Les retours ne sont pas encore déduits.') }}</p>
    </div>
</x-equipe>
