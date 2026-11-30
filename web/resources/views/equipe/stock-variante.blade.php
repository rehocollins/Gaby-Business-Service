@php
    use Illuminate\Support\Carbon;

    $motifs = [
        'restock' => 'Entrée de stock', 'removal' => 'Retrait', 'correction' => 'Correction après comptage',
        'order' => 'Commande', 'cancellation' => 'Annulation de commande', 'demo_initial' => 'Stock d’essai',
    ];
@endphp

<x-equipe titre="Stock : {{ $variant->product_name }}">
    <p class="mt-1 text-sm text-neutral-600">{{ $variant->label }}{{ $variant->sku ? ' · '.$variant->sku : '' }}</p>
    <p class="bloc mt-4 max-w-xl bg-white text-sm">Quantité disponible en ligne : <strong class="text-2xl text-vert">{{ $variant->stock }}</strong></p>

    @if ($canAdjust)
        <form method="post" action="{{ route('staff.stock.adjust', $variant->id) }}" class="bloc mt-4 max-w-xl space-y-3 bg-white">
            @csrf
            <input type="hidden" name="request_id" value="{{ $requestId }}">
            {{-- Sert à refuser une correction si le stock a bougé pendant le comptage. --}}
            <input type="hidden" name="expected" value="{{ $variant->stock }}">
            <fieldset class="space-y-1 text-sm">
                <legend class="font-bold">Que faites-vous ?</legend>
                <label class="flex items-center gap-2"><input type="radio" name="type" value="add" required @checked(old('type') === 'add')> J’ajoute des unités à la réserve en ligne</label>
                <label class="flex items-center gap-2"><input type="radio" name="type" value="remove" @checked(old('type') === 'remove')> J’en retire (perte, casse, retour au magasin)</label>
                <label class="flex items-center gap-2"><input type="radio" name="type" value="set" @checked(old('type') === 'set')> Je corrige après comptage (j’indique la quantité comptée)</label>
            </fieldset>
            <label class="block text-sm font-semibold">Quantité
                <input name="quantity" required inputmode="numeric" value="{{ old('quantity') }}" class="saisie">
            </label>
            <button class="bouton-principal">Enregistrer le mouvement</button>
        </form>
    @endif

    <section class="mt-6" aria-labelledby="titre-historique">
        <h2 id="titre-historique" class="font-bold">Historique (50 derniers mouvements)</h2>
        <ul class="mt-2 space-y-2">
            @forelse ($movements as $m)
                <li class="bloc flex items-center justify-between gap-3 bg-white !p-3 text-sm">
                    <span>
                        {{ $motifs[$m->reason] ?? $m->reason }}{{ $m->order_number ? ' '.$m->order_number : '' }}
                        <span class="block text-xs text-neutral-600">
                            {{ Carbon::parse($m->created_at, 'UTC')->timezone('Africa/Douala')->format('d/m/Y à H:i') }}
                            @if ($m->author)
                                · {{ $m->author_role === 'customer' ? 'Client' : $m->author }}
                            @endif
                        </span>
                    </span>
                    <strong class="text-lg {{ $m->delta < 0 ? 'text-epice' : 'text-vert' }}">{{ $m->delta > 0 ? '+' : '' }}{{ $m->delta }}</strong>
                </li>
            @empty
                <li class="text-sm text-neutral-600">Aucun mouvement.</li>
            @endforelse
        </ul>
    </section>

    <p class="mt-4 text-sm"><a href="{{ route('staff.product', $variant->product_id) }}" class="underline {{ \App\Domain\Staff\Ability::ManageCatalog->allows(\App\Domain\Staff\Role::tryFrom(auth()->user()->role)) ? '' : 'hidden' }}">Ouvrir la fiche du produit</a></p>
</x-equipe>
