@php
    use App\Domain\Orders\OrderMessage;
    use App\Domain\Orders\OrderStatus;
    use App\Support\Money;

    $statut = OrderStatus::from($order->status);
    $heure = fn (string $date) => \Illuminate\Support\Carbon::parse($date, 'UTC')->timezone('Africa/Douala')->format(__('d/m/Y à H:i'));
@endphp

<x-mise-en-page :titre="__('Commande :numero', ['numero' => $order->number])">
    {{-- « data-commande-enregistree » : le panier de l'appareil est vidé par panier.js --}}
    <div class="conteneur max-w-xl py-6" @if ($justPlaced) data-commande-enregistree @endif>
        <h1 class="text-2xl font-bold text-vert">{{ $justPlaced ? __('Commande enregistrée ✓') : __('Votre commande') }}</h1>
        <p class="mt-2 text-lg font-bold">N° {{ $order->number }}</p>
        <p class="mt-1 text-sm">{{ __('État :') }} <strong>{{ $statut->label($order->fulfillment_method) }}</strong></p>
        @if ($statut === OrderStatus::Pending && $order->expires_at)
            <p class="mt-1 text-sm">{{ __('Sans confirmation de notre part avant le') }} <strong>{{ $heure($order->expires_at) }}</strong>{{ __(', elle sera annulée automatiquement.') }}</p>
        @endif

        <ul class="mt-4 divide-y divide-neutral-200 rounded-2xl border border-neutral-200 p-4 text-sm">
            @foreach ($items as $item)
                <li class="flex justify-between gap-3 py-2"><span>{{ $item->quantity }} × {{ $item->product_name }}@if ($item->variant_label !== 'Standard') <span class="text-neutral-600">({{ $item->variant_label }})</span>@endif</span><span class="shrink-0">{{ Money::fcfa((int) $item->total) }}</span></li>
            @endforeach
            <li class="flex justify-between gap-3 py-2"><span>{{ OrderMessage::reception($order) }}</span><span class="shrink-0">{{ (int) $order->delivery_fee === 0 ? __('GRATUIT') : Money::fcfa((int) $order->delivery_fee) }}</span></li>
            @if ((int) $order->discount_amount > 0)<li class="flex justify-between gap-3 py-2 text-vert"><span>{{ __('Réduction') }} ({{ $order->discount_code }})</span><span>−{{ Money::fcfa((int) $order->discount_amount) }}</span></li>@endif
            <li class="flex justify-between gap-3 pt-3 text-lg font-bold"><span>{{ __('Total') }}</span><span>{{ Money::fcfa((int) $order->total) }}</span></li>
        </ul>
        <p class="mt-2 text-sm text-neutral-600">{{ __('Paiement :') }} {{ OrderMessage::paymentChoice($order) }}. {{ __('Aucun paiement n’est effectué sur ce site.') }}</p>
        @if ($order->fulfillment_method === 'shipping' && $statut !== OrderStatus::Cancelled)
            <p class="mt-2 rounded-xl bg-creme p-3 text-sm font-semibold">{{ __('Expédition : le colis part après le paiement.') }} <strong>{{ __('Attendez notre confirmation') }}</strong> {{ __('avant de payer. Ne communiquez jamais votre code secret Mobile Money.') }}</p>
        @endif

        @if ($statut !== OrderStatus::Cancelled)
            <h2 class="mt-6 font-bold">{{ __('Envoyez le récapitulatif à la boutique') }}</h2>
            <pre id="recapitulatif" class="mt-2 whitespace-pre-wrap rounded-xl bg-creme p-4 text-xs">{{ $message }}</pre>
            @if ($whatsapp)
                <a href="{{ $whatsapp }}" target="_blank" rel="noopener noreferrer" class="bouton-principal mt-3 w-full">{{ __('Envoyer sur WhatsApp') }}</a>
            @else
                <p class="mt-2 text-sm font-semibold text-epice">{{ __('Le numéro WhatsApp de la boutique n’est pas encore réglé : copiez le récapitulatif.') }}</p>
            @endif
            <button type="button" class="bouton-secondaire mt-2 w-full" data-copier-recapitulatif>{{ __('Copier le récapitulatif') }}</button>
            <p role="status" class="mt-1 text-center text-sm text-vert" data-copie></p>
        @endif

        @if (count($payments) > 0)
            <h2 class="mt-6 font-bold">{{ __('Paiements et reçus') }}</h2>
            <x-recus :payments="$payments"/>
        @endif

        @if ($order->user_id === null)
            <p class="mt-6 rounded-xl border border-neutral-200 p-3 text-sm">{{ __('Vous avez commandé sans compte :') }} <strong>{{ __('notez le numéro :numero', ['numero' => $order->number]) }}</strong>. {{ __('Cette page reste consultable pendant 48 heures, dans ce navigateur seulement.') }}</p>
        @endif

        <p class="mt-6 flex justify-center gap-5 text-sm">
            @if ($order->user_id !== null)<a href="{{ route('account') }}" class="text-vert underline">{{ __('Mes commandes') }}</a>@endif
            <a href="{{ route('home') }}" class="text-vert underline">{{ __('Retour à la boutique') }}</a>
        </p>
    </div>
</x-mise-en-page>
