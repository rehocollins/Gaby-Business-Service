@php
    use App\Domain\Returns\ProcessReturn;
    use App\Support\Money;
@endphp

<x-equipe :titre="__('Retours')">
    <p class="mt-2 max-w-2xl text-sm text-neutral-600">{{ __('Pour enregistrer un retour, ouvrez la commande livrée ou retirée.') }}</p>
    <ul class="mt-4 max-w-2xl space-y-3">
        @forelse ($returns as $r)
            <li>
                <a href="{{ route('staff.order', $r->order_id) }}#retours" class="bloc block bg-white hover:border-vert">
                    <span class="flex flex-wrap items-center justify-between gap-2">
                        <strong class="text-vert">{{ $r->number }}</strong>
                        <span class="rounded-full bg-creme px-3 py-1 text-xs font-semibold text-vert">{{ __(ProcessReturn::STATUSES[$r->status]) }}</span>
                    </span>
                    <span class="mt-1 block text-sm">{{ $r->order_number }} · {{ $r->first_name }} {{ $r->last_name }}</span>
                    @if ($r->status === 'received')
                        <span class="mt-1 block text-sm">{{ __('Montant rendu :') }} {{ Money::fcfa((int) $r->merchandise_amount + (int) $r->delivery_refund) }}</span>
                    @endif
                </a>
            </li>
        @empty
            <li class="rounded-xl border border-dashed border-neutral-300 bg-white p-6 text-sm text-neutral-600">{{ __('Aucun retour.') }}</li>
        @endforelse
    </ul>
</x-equipe>
