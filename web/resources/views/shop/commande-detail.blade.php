@php
    use App\Domain\Orders\OrderMessage;
    use App\Domain\Orders\OrderStatus;
    use App\Domain\Payments\Balance;
    use App\Domain\Returns\ProcessReturn;
    use App\Support\Money;

    $heure = fn (string $date) => \Illuminate\Support\Carbon::parse($date, 'UTC')->timezone('Africa/Douala')->format(__('d/m/Y à H:i'));
    $solde = Balance::of($order);
@endphp

<x-mise-en-page :titre="__('Commande :numero', ['numero' => $order->number])">
    <article class="conteneur max-w-2xl py-6">
        <h1 class="text-2xl font-bold text-vert">{{ __('Commande :numero', ['numero' => $order->number]) }}</h1>
        <p class="mt-1 text-sm"><span class="rounded-full bg-creme px-3 py-1 font-semibold text-vert">{{ OrderStatus::from($order->status)->label($order->fulfillment_method) }}</span> {{ __('Passée le') }} {{ $heure($order->created_at) }}</p>

        <section class="mt-4 rounded-xl border border-neutral-200 p-4 text-sm" aria-labelledby="titre-articles">
            <h2 id="titre-articles" class="font-bold">{{ __('Articles') }}</h2>
            <ul class="mt-1 space-y-1">
                @foreach ($items as $item)
                    <li class="flex justify-between gap-3"><span>{{ $item->quantity }} × {{ $item->product_name }}@if ($item->variant_label !== 'Standard') ({{ $item->variant_label }})@endif</span><span class="shrink-0">{{ Money::fcfa((int) $item->total) }}</span></li>
                @endforeach
            </ul>
            <p class="mt-2">{{ OrderMessage::reception($order) }} · {{ (int) $order->delivery_fee === 0 ? __('GRATUIT') : Money::fcfa((int) $order->delivery_fee) }}</p>
            @if ((int) $order->discount_amount > 0)<p>{{ __('Réduction') }} : −{{ Money::fcfa((int) $order->discount_amount) }}</p>@endif
            <p class="mt-1 font-bold">{{ __('Total :') }} {{ Money::fcfa((int) $order->total) }}</p>
            @if ((int) $order->returned_amount > 0)<p>{{ __('Montant rendu :') }} {{ Money::fcfa((int) $order->returned_amount) }}</p>@endif
            <p class="font-semibold">
                @if ($solde > 0) {{ __('Reste à payer :') }} {{ Money::fcfa($solde) }}
                @elseif ($solde < 0) {{ __('À vous rembourser :') }} {{ Money::fcfa(-$solde) }}
                @else {{ __('Rien à payer') }}
                @endif
            </p>
        </section>

        <section class="mt-4 text-sm" aria-labelledby="titre-suivi">
            <h2 id="titre-suivi" class="font-bold">{{ __('Suivi') }}</h2>
            <ul class="mt-1 space-y-1">
                <li>{{ $heure($order->created_at) }} · {{ __('Commande passée') }}</li>
                @foreach ($steps as $step)
                    <li>{{ $heure($step->created_at) }} · {{ $step->type === 'update' ? __('Commande modifiée') : OrderStatus::from($step->to_status)->label($order->fulfillment_method) }}</li>
                @endforeach
            </ul>
        </section>

        @if (count($payments) > 0)
            <section class="mt-4 text-sm" aria-labelledby="titre-paiements">
                <h2 id="titre-paiements" class="font-bold">{{ __('Paiements et reçus') }}</h2>
                <x-recus :payments="$payments"/>
            </section>
        @endif

        @if (count($returns) > 0)
            <section class="mt-4 text-sm" aria-labelledby="titre-retours">
                <h2 id="titre-retours" class="font-bold">{{ __('Retours') }}</h2>
                <ul class="mt-1 space-y-1">
                    @foreach ($returns as $r)
                        <li>{{ $r->number }} · {{ __(ProcessReturn::STATUSES[$r->status]) }}@if ($r->status === 'received') · {{ Money::fcfa((int) $r->merchandise_amount + (int) $r->delivery_refund) }}@endif</li>
                    @endforeach
                </ul>
            </section>
        @endif

        <p class="mt-4 text-xs text-neutral-600">{{ __('Ce document n’est pas une facture.') }}</p>
        <div class="mt-3 flex flex-wrap gap-2 print:hidden">
            @if ($whatsapp)<a href="{{ $whatsapp }}" target="_blank" rel="noopener noreferrer" class="bouton-principal">{{ __('Écrivez-nous sur WhatsApp') }}</a>@endif
            <button type="button" data-imprimer class="bouton-secondaire">{{ __('Imprimer ou enregistrer en PDF') }}</button>
        </div>
        <p class="mt-3 text-sm text-neutral-600 print:hidden">{{ __('Pour modifier, annuler ou rendre un article, écrivez-nous sur WhatsApp.') }}</p>
    </article>
</x-mise-en-page>
