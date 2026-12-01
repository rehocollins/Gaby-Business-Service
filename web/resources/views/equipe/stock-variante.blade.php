@php
    use Illuminate\Support\Carbon;

    $motifs = [
        'restock' => __('Entrée de stock'), 'removal' => __('Retrait'), 'correction' => __('Correction après comptage'),
        'order' => __('Commande'), 'cancellation' => __('Annulation de commande'), 'order_update' => __('Modification de commande'), 'return' => __('Retour'), 'expiry' => __('Péremption'), 'lot_blocked' => __('Lot bloqué'), 'lot_released' => __('Lot débloqué'), 'demo_initial' => __('Stock d’essai'),
    ];
@endphp

<x-equipe :titre="__('Stock : :nom', ['nom' => $variant->product_name])">
    <p class="mt-1 text-sm text-neutral-600">{{ $variant->label }}{{ $variant->sku ? ' · '.$variant->sku : '' }}</p>
    <p class="bloc mt-4 max-w-xl bg-white text-sm">{{ __('Quantité disponible en ligne :') }} <strong class="text-2xl text-vert">{{ $variant->stock }}</strong></p>

    <p class="mt-3"><a href="{{ route('staff.lots', $variant->product_id) }}" class="text-sm font-semibold text-vert underline">{{ __('Lots et dates de péremption') }}</a></p>
    @if ($canAdjust && ! \App\Domain\Stock\Lots::tracked($variant->id))
        <form method="post" action="{{ route('staff.stock.adjust', $variant->id) }}" class="bloc mt-4 max-w-xl space-y-3 bg-white">
            @csrf
            <input type="hidden" name="request_id" value="{{ $requestId }}">
            {{-- Sert à refuser une correction si le stock a bougé pendant le comptage. --}}
            <input type="hidden" name="expected" value="{{ $variant->stock }}">
            <fieldset class="space-y-1 text-sm">
                <legend class="font-bold">{{ __('Que faites-vous ?') }}</legend>
                <label class="flex items-center gap-2"><input type="radio" name="type" value="add" required @checked(old('type') === 'add')> {{ __('J’ajoute des unités à la réserve en ligne') }}</label>
                <label class="flex items-center gap-2"><input type="radio" name="type" value="remove" @checked(old('type') === 'remove')> {{ __('J’en retire (perte, casse, retour au magasin)') }}</label>
                <label class="flex items-center gap-2"><input type="radio" name="type" value="set" @checked(old('type') === 'set')> {{ __('Je corrige après comptage (j’indique la quantité comptée)') }}</label>
            </fieldset>
            <label class="block text-sm font-semibold">{{ __('Quantité') }}
                <input name="quantity" required inputmode="numeric" value="{{ old('quantity') }}" class="saisie">
            </label>
            <button class="bouton-principal">{{ __('Enregistrer le mouvement') }}</button>
        </form>
    @endif

    <section class="mt-6" aria-labelledby="titre-historique">
        <h2 id="titre-historique" class="font-bold">{{ __('Historique (50 derniers mouvements)') }}</h2>
        <ul class="mt-2 space-y-2">
            @forelse ($movements as $m)
                <li class="bloc flex items-center justify-between gap-3 bg-white !p-3 text-sm">
                    <span>
                        {{ $motifs[$m->reason] ?? $m->reason }}{{ $m->order_number ? ' '.$m->order_number : '' }}
                        <span class="block text-xs text-neutral-600">
                            {{ Carbon::parse($m->created_at, 'UTC')->timezone('Africa/Douala')->format(__('d/m/Y à H:i')) }}
                            @if ($m->author)
                                · {{ $m->author_role === 'customer' ? __('Client') : $m->author }}
                            @endif
                        </span>
                    </span>
                    <strong class="text-lg {{ $m->delta < 0 ? 'text-epice' : 'text-vert' }}">{{ $m->delta > 0 ? '+' : '' }}{{ $m->delta }}</strong>
                </li>
            @empty
                <li class="text-sm text-neutral-600">{{ __('Aucun mouvement.') }}</li>
            @endforelse
        </ul>
    </section>

    <p class="mt-4 text-sm"><a href="{{ route('staff.product', $variant->product_id) }}" class="underline {{ \App\Domain\Staff\Ability::ManageCatalog->allows(\App\Domain\Staff\Role::tryFrom(auth()->user()->role)) ? '' : 'hidden' }}">{{ __('Ouvrir la fiche du produit') }}</a></p>
</x-equipe>
