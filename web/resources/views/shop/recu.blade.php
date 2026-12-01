@php
    use App\Support\Money;

    $report = $payment->method === 'transfer';
    $titre = $report ? __('Report entre commandes') : ($payment->amount < 0 ? __('Reçu de remboursement') : __('Reçu de paiement'));
    $moyens = ['cash' => __('Espèces'), 'orange_money' => __('Orange Money'), 'mtn_momo' => __('MTN MoMo'), 'transfer' => __('Report')];
    $numero = sprintf('REC-%06d', $payment->id);
    // La situation juste après cette écriture, enregistrée avec elle : le reçu ne change plus.
    $solde = (int) $payment->balance_after_due;
@endphp

<x-mise-en-page :titre="$titre.' '.$numero">
    <article class="conteneur max-w-xl py-6">
        <img src="/images/marque/logo-horizontal.webp" alt="Gaby Business &amp; Services" width="800" height="236" class="h-auto w-48">
        <h1 class="mt-4 text-2xl font-bold text-vert">{{ $titre }}</h1>
        <p class="mt-1 text-sm font-bold text-epice">{{ __('Ce document n’est pas une facture.') }}</p>

        <dl class="mt-4 grid grid-cols-2 gap-y-2 rounded-xl border border-neutral-200 p-4 text-sm">
            <dt>{{ __('Numéro du reçu') }}</dt><dd class="text-right font-semibold">{{ $numero }}</dd>
            <dt>{{ __('Date') }}</dt><dd class="text-right">{{ \Illuminate\Support\Carbon::parse($payment->created_at, 'UTC')->timezone('Africa/Douala')->format(__('d/m/Y à H:i')) }}</dd>
            <dt>{{ __('Commande') }}</dt><dd class="text-right">{{ $order->number }}</dd>
            <dt>{{ __('Client') }}</dt><dd class="text-right break-words">{{ $order->first_name }} {{ $order->last_name }}</dd>
            <dt>{{ $payment->amount < 0 ? ($report ? __('Somme sortie de cette commande') : __('Somme rendue')) : ($report ? __('Somme ajoutée à cette commande') : __('Somme reçue')) }}</dt><dd class="text-right text-base font-bold">{{ Money::fcfa(abs((int) $payment->amount)) }}</dd>
            <dt>{{ __('Moyen') }}</dt><dd class="text-right">{{ $moyens[$payment->method] ?? $payment->method }}</dd>
            @if ($payment->reference)<dt>{{ __('Référence') }}</dt><dd class="text-right break-all">{{ $payment->reference }}</dd>@endif
            <dt>{{ $solde < 0 ? __('Restait à rembourser après ceci') : __('Restait à payer après ceci') }}</dt><dd class="text-right font-semibold">{{ Money::fcfa(abs($solde)) }}</dd>
        </dl>
        <p class="mt-3 text-xs text-neutral-600">Gaby Business &amp; Services · Yaoundé</p>
        <button type="button" data-imprimer class="bouton-principal mt-4 print:hidden">{{ __('Imprimer ou enregistrer en PDF') }}</button>
    </article>
</x-mise-en-page>
