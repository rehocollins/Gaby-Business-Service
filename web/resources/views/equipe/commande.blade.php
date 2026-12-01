@php
    use App\Domain\Orders\OrderMessage;
    use App\Domain\Orders\OrderStatus;
    use App\Domain\Payments\Balance;
    use App\Support\Money;

    $heure = fn (string $date) => \Illuminate\Support\Carbon::parse($date, 'UTC')->timezone('Africa/Douala')->format('d/m/Y à H:i');
    $statut = OrderStatus::from($order->status);
    $livraison = $order->fulfillment_method === 'delivery';
    $expedition = $order->fulfillment_method === 'shipping';
    $solde = Balance::of($order);
    $facturation = $order->billing_address ? json_decode($order->billing_address, true) : null;
    $moyens = ['cash' => 'Espèces', 'orange_money' => 'Orange Money', 'mtn_momo' => 'MTN MoMo'];

    // Boutons d'étape : l'annulation a son propre formulaire. Un livreur ne fait que partir et livrer.
    $etapes = array_filter(OrderStatus::cases(), fn (OrderStatus $vers) => $vers !== OrderStatus::Cancelled
        && $statut->canBecome($vers, $order->fulfillment_method)
        && (! $courier || in_array($vers, [OrderStatus::Delivering, OrderStatus::Delivered], true)));
    $libelles = ['confirmed' => 'Confirmer la commande', 'delivering' => $expedition ? 'Marquer « expédiée »' : 'Partir en livraison', 'ready' => 'Prête à retirer', 'delivered' => $order->fulfillment_method === 'pickup' ? 'Marquer « retirée »' : 'Marquer « livrée »'];
    $nomLivreur = $couriers->firstWhere('id', $order->courier_id)?->name;
@endphp

<x-equipe titre="Commande {{ $order->number }}">
    <p class="mt-1 text-sm"><a href="{{ route('staff.orders') }}" class="underline">← Toutes les commandes</a></p>

    <div class="mt-3 flex max-w-3xl flex-wrap items-center gap-3">
        <span class="rounded-full bg-vert px-3 py-1 text-sm font-semibold text-white">{{ $statut->label($order->fulfillment_method) }}</span>
        <span class="text-sm text-neutral-600">Passée le {{ $heure($order->created_at) }}</span>
    </div>
    @if ($statut === OrderStatus::Pending && $order->expires_at)
        <p class="mt-2 max-w-3xl text-sm font-semibold">À confirmer avant le {{ $heure($order->expires_at) }}, sinon elle sera annulée automatiquement (si rien n’a été payé).</p>
    @endif
    @if ($statut === OrderStatus::Delivered && $solde > 0)
        <p class="mt-2 max-w-3xl rounded-xl border border-epice bg-white p-3 text-sm font-semibold text-epice">Livrée mais pas entièrement payée : il reste {{ Money::fcfa($solde) }}.</p>
    @endif

    <section class="bloc mt-4 max-w-3xl bg-white" aria-labelledby="titre-client">
        <h2 id="titre-client" class="font-bold">{{ ['delivery' => 'Client et livraison', 'shipping' => 'Client et expédition', 'pickup' => 'Client et retrait'][$order->fulfillment_method] }}</h2>
        <dl class="mt-2 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
            <div><dt class="inline text-neutral-600">Nom :</dt> <dd class="inline">{{ $order->first_name }} {{ $order->last_name }}</dd></div>
            <div><dt class="inline text-neutral-600">WhatsApp :</dt> <dd class="inline"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $order->whatsapp_phone) }}" class="underline">{{ $order->whatsapp_phone }}</a></dd></div>
            @if ($order->secondary_phone)<div><dt class="inline text-neutral-600">2ᵉ numéro :</dt> <dd class="inline">{{ $order->secondary_phone }}</dd></div>@endif
            @unless ($courier)<div><dt class="inline text-neutral-600">Contact :</dt> <dd class="inline break-all">{{ $order->contact }}</dd></div>@endunless
            @if ($expedition)
                <div><dt class="inline text-neutral-600">Ville :</dt> <dd class="inline">{{ $order->city }}</dd></div>
                <div><dt class="inline text-neutral-600">Quartier ou agence :</dt> <dd class="inline">{{ $order->neighborhood }}</dd></div>
                <div><dt class="inline text-neutral-600">Destination :</dt> <dd class="inline">{{ $order->delivery_zone_name }}</dd></div>
            @elseif ($livraison)
                <div><dt class="inline text-neutral-600">Quartier :</dt> <dd class="inline">{{ $order->neighborhood }}, {{ $order->city }}</dd></div>
                <div><dt class="inline text-neutral-600">Repère :</dt> <dd class="inline">{{ $order->landmark }}</dd></div>
                <div><dt class="inline text-neutral-600">Zone :</dt> <dd class="inline">{{ $order->delivery_zone_name }}</dd></div>
            @else
                <div><dt class="inline text-neutral-600">Point de retrait :</dt> <dd class="inline">{{ $order->pickup_name }}, {{ $order->pickup_address }}</dd></div>
            @endif
        </dl>
        @if ($order->note)<p class="mt-2 whitespace-pre-line rounded-lg bg-creme p-2 text-sm">Note : {{ $order->note }}</p>@endif
        @if ($facturation && ! $courier)
            <p class="mt-2 text-sm text-neutral-600">Facturation : {{ implode(', ', array_filter($facturation)) }}</p>
        @endif
        @if ($order->user_id === null && $statut === OrderStatus::Pending)
            <p class="mt-2 rounded-lg border border-epice p-2 text-sm font-semibold text-epice">Commande sans compte : vérifiez avec le client, par appel ou WhatsApp, avant de la confirmer.</p>
        @endif
        @unless ($courier)
            <a href="{{ OrderMessage::whatsappLink($order->whatsapp_phone, OrderMessage::toCustomer($order)) }}" target="_blank" rel="noopener noreferrer" class="bouton-secondaire mt-3">Écrire au client sur WhatsApp</a>
            <p class="mt-1 text-xs text-neutral-600">Un message est préparé selon l’état de la commande. Rien n’est envoyé sans vous.</p>
        @endunless
    </section>

    <section class="bloc mt-4 max-w-3xl bg-white" aria-labelledby="titre-articles">
        <h2 id="titre-articles" class="font-bold">Articles</h2>
        <ul class="mt-2 divide-y divide-neutral-200 text-sm">
            @foreach ($items as $item)
                <li class="flex justify-between gap-3 py-2">
                    <span>{{ $item->quantity }} × {{ $item->product_name }}@if ($item->variant_label !== 'Standard') ({{ $item->variant_label }})@endif
                        <span class="block text-xs text-neutral-600">{{ Money::fcfa((int) $item->unit_price) }} l’unité</span></span>
                    <span class="shrink-0">{{ Money::fcfa((int) $item->total) }}</span>
                </li>
            @endforeach
        </ul>
        <dl class="mt-2 space-y-1 border-t border-neutral-200 pt-2 text-sm">
            <div class="flex justify-between"><dt>{{ $expedition ? 'Expédition' : 'Livraison' }}</dt><dd>{{ (int) $order->delivery_fee === 0 ? 'GRATUIT' : Money::fcfa((int) $order->delivery_fee) }}</dd></div>
            <div class="flex justify-between font-bold"><dt>Total</dt><dd>{{ Money::fcfa((int) $order->total) }}</dd></div>
            @unless ($courier)<div class="flex justify-between"><dt>Déjà encaissé</dt><dd>{{ Money::fcfa((int) $order->amount_paid) }}</dd></div>@endunless
            <div class="flex justify-between text-base font-bold {{ $solde < 0 ? 'text-epice' : 'text-vert' }}"><dt>{{ $solde < 0 ? 'À rembourser' : 'Reste à encaisser' }}</dt><dd>{{ Money::fcfa(abs($solde)) }}</dd></div>
        </dl>
        <p class="mt-1 text-xs text-neutral-600">Paiement choisi : {{ OrderMessage::paymentChoice($order) }}.</p>
    </section>

    @if ($livraison && ! $courier && in_array($statut, [OrderStatus::Confirmed, OrderStatus::Delivering], true))
        <section class="bloc mt-4 max-w-3xl bg-white" aria-labelledby="titre-livreur">
            <h2 id="titre-livreur" class="font-bold">Livreur{{ $nomLivreur ? " : $nomLivreur" : '' }}</h2>
            @if ($couriers->isEmpty())
                <p class="mt-1 text-sm text-neutral-600">Aucun compte livreur actif. Il en faut un pour passer la commande « en livraison ».</p>
            @else
                <form method="post" action="{{ route('staff.order.courier', $order->id) }}" class="mt-2 flex flex-wrap items-end gap-2">
                    @csrf
                    <label class="flex-1 text-sm">Choisir
                        <select name="livreur" class="saisie">
                            @foreach ($couriers as $c)<option value="{{ $c->id }}" @selected($c->id === $order->courier_id)>{{ $c->name }}</option>@endforeach
                        </select>
                    </label>
                    <button class="bouton-secondaire">Attribuer</button>
                </form>
            @endif
        </section>
    @endif

    @if ($expedition && $solde > 0 && $statut === OrderStatus::Confirmed)
        <p class="mt-4 max-w-3xl rounded-xl border border-epice bg-white p-3 text-sm font-semibold text-epice">Expédition à payer d’avance : enregistrez le paiement complet ({{ Money::fcfa($solde) }} restants) avant de marquer « expédiée ».</p>
    @endif

    @if ($etapes)
        <section class="mt-4 flex max-w-3xl flex-wrap gap-2" aria-label="Étape suivante">
            @foreach ($etapes as $vers)
                <form method="post" action="{{ route('staff.order.status', $order->id) }}">
                    @csrf
                    <input type="hidden" name="statut" value="{{ $vers->value }}">
                    <button class="bouton-principal">{{ $libelles[$vers->value] }}</button>
                </form>
            @endforeach
        </section>
    @endif

    @if ($manager)
        <section class="bloc mt-4 max-w-3xl bg-white" aria-labelledby="titre-paiement">
            <h2 id="titre-paiement" class="font-bold">Paiements</h2>
            <p class="mt-1 text-sm text-neutral-600">Notez ce que vous avez <strong>réellement reçu ou rendu</strong>. Vérifiez sur votre compte : une capture d’écran du client ne suffit pas.</p>
            @if ($payments->isNotEmpty())
                <ul class="mt-2 space-y-1 text-sm">
                    @foreach ($payments as $p)
                        <li>{{ $heure($p->created_at) }} · <strong>{{ $p->amount < 0 ? 'Remboursement' : 'Encaissement' }} {{ Money::fcfa(abs((int) $p->amount)) }}</strong> · {{ $moyens[$p->method] ?? $p->method }}@if ($p->reference) · réf. {{ $p->reference }}@endif · {{ $p->author }}</li>
                    @endforeach
                </ul>
            @endif
            <form method="post" action="{{ route('staff.order.payment', $order->id) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
                @csrf
                {{-- Un nouvel identifiant à chaque affichage : un double appui ne compte qu'une fois. --}}
                <input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                <label class="text-sm">Opération
                    <select name="sens" class="saisie">
                        <option value="encaissement">Encaissement</option>
                        <option value="remboursement" @selected(old('sens') === 'remboursement')>Remboursement</option>
                    </select>
                </label>
                <label class="text-sm">Montant (FCFA)<input name="montant" inputmode="numeric" value="{{ old('montant') }}" class="saisie" required></label>
                <label class="text-sm">Moyen
                    <select name="moyen" class="saisie">
                        @foreach (array_keys(config('shop.payment_methods')) as $m)<option value="{{ $m }}" @selected(old('moyen') === $m)>{{ $moyens[$m] ?? $m }}</option>@endforeach
                    </select>
                </label>
                <label class="text-sm">Référence (obligatoire pour Mobile Money)<input name="reference" maxlength="120" value="{{ old('reference') }}" class="saisie"></label>
                <div class="sm:col-span-2"><button class="bouton-secondaire">Enregistrer l’écriture</button></div>
            </form>
        </section>

        @if ($statut->canBecome(OrderStatus::Cancelled, $order->fulfillment_method))
            <details class="bloc mt-4 max-w-3xl bg-white">
                <summary class="cursor-pointer font-semibold text-epice">Annuler la commande</summary>
                <form method="post" action="{{ route('staff.order.cancel', $order->id) }}" class="mt-3">
                    @csrf
                    <p class="text-sm text-neutral-600">Le stock est remis en vente. Aucun remboursement n’est fait automatiquement.</p>
                    <label class="mt-2 block text-sm">Motif<textarea name="motif" rows="3" maxlength="1000" class="saisie" required>{{ old('motif') }}</textarea></label>
                    @if ($statut === OrderStatus::Delivering)
                        <label class="mt-2 flex gap-2 text-sm"><input type="checkbox" name="marchandise_revenue" value="1" class="mt-1 size-4 accent-vert"> La marchandise est revenue à la boutique.</label>
                    @endif
                    <button class="bouton-secondaire mt-3">Confirmer l’annulation</button>
                </form>
            </details>
        @endif
    @endif

    @if ($events->isNotEmpty())
        <section class="mt-6 max-w-3xl" aria-labelledby="titre-historique">
            <h2 id="titre-historique" class="font-bold">Historique</h2>
            <ul class="mt-2 space-y-1 text-sm text-neutral-700">
                @foreach ($events as $e)
                    <li>{{ $heure($e->created_at) }} ·
                        @if ($e->type === 'status') {{ OrderStatus::from($e->to_status)->label($order->fulfillment_method) }}@elseif ($e->type === 'courier') Livreur attribué @else {{ $e->type }} @endif
                        · {{ $e->author ?? 'automatique' }}@if ($e->reason) · « {{ $e->reason }} »@endif</li>
                @endforeach
            </ul>
        </section>
    @endif
</x-equipe>
