@php
    use App\Domain\Orders\OrderMessage;
    use App\Domain\Orders\OrderStatus;
    use App\Domain\Payments\Balance;
    use App\Support\Money;

    $heure = fn (string $date) => \Illuminate\Support\Carbon::parse($date, 'UTC')->timezone('Africa/Douala')->format(__('d/m/Y à H:i'));
    $statut = OrderStatus::from($order->status);
    $livraison = $order->fulfillment_method === 'delivery';
    $expedition = $order->fulfillment_method === 'shipping';
    $solde = Balance::of($order);
    $facturation = $order->billing_address ? json_decode($order->billing_address, true) : null;
    $moyens = ['cash' => __('Espèces'), 'orange_money' => __('Orange Money'), 'mtn_momo' => __('MTN MoMo'), 'saspay' => __('SasPay')];
    $nomMoyen = $moyens + ['transfer' => __('Report')];

    // Boutons d'étape : l'annulation a son propre formulaire. Un livreur ne fait que partir et livrer.
    $etapes = array_filter(OrderStatus::cases(), fn (OrderStatus $vers) => $vers !== OrderStatus::Cancelled
        && $statut->canBecome($vers, $order->fulfillment_method)
        && (! $courier || in_array($vers, [OrderStatus::Delivering, OrderStatus::Delivered], true)));
    $libelles = ['confirmed' => __('Confirmer la commande'), 'delivering' => $expedition ? __('Marquer « expédiée »') : __('Partir en livraison'), 'ready' => __('Prête à retirer'), 'delivered' => $order->fulfillment_method === 'pickup' ? __('Marquer « retirée »') : __('Marquer « livrée »')];
    $nomLivreur = $couriers->firstWhere('id', $order->courier_id)?->name;
@endphp

<x-equipe :titre="__('Commande :numero', ['numero' => $order->number])">
    <p class="mt-1 text-sm"><a href="{{ route('staff.orders') }}" class="underline">← {{ __('Toutes les commandes') }}</a></p>

    <div class="mt-3 flex max-w-3xl flex-wrap items-center gap-3">
        <span class="rounded-full bg-vert px-3 py-1 text-sm font-semibold text-white">{{ $statut->label($order->fulfillment_method) }}</span>
        <span class="text-sm text-neutral-600">{{ __('Passée le') }} {{ $heure($order->created_at) }}</span>
    </div>
    @if ($statut === OrderStatus::Pending && $order->expires_at)
        <p class="mt-2 max-w-3xl text-sm font-semibold">{{ __('À confirmer avant le :date, sinon elle sera annulée automatiquement (si rien n’a été payé).', ['date' => $heure($order->expires_at)]) }}</p>
    @endif
    @if ($statut === OrderStatus::Delivered && $solde > 0)
        <p class="mt-2 max-w-3xl rounded-xl border border-epice bg-white p-3 text-sm font-semibold text-epice">{{ __('Livrée mais pas entièrement payée : il reste :montant.', ['montant' => Money::fcfa($solde)]) }}</p>
    @endif

    @if ($change)
        <section class="mt-3 max-w-3xl rounded-xl border-2 border-or bg-white p-3" aria-label="{{ __('Client à prévenir') }}">
            <p class="text-sm font-semibold">{{ $change->type === 'update' ? __('La commande a été modifiée : le client n’est pas encore marqué comme prévenu.') : __('Le client n’est pas encore marqué comme prévenu de ce changement.') }}</p>
            <div class="mt-2 flex flex-wrap gap-2">
                <a href="{{ OrderMessage::whatsappLink($order->whatsapp_phone, OrderMessage::toCustomer($order, $change, $items)) }}" target="_blank" rel="noopener noreferrer" class="bouton-principal">{{ __('Préparer le message WhatsApp') }}</a>
                <form method="post" action="{{ route('staff.order.informed', $order->id) }}">
                    @csrf
                    <input type="hidden" name="changement" value="{{ $change->id }}">
                    <button class="bouton-secondaire">{{ __('Marquer comme prévenu') }}</button>
                </form>
            </div>
            <p class="mt-1 text-xs text-neutral-600">{{ __('La boutique ne peut pas vérifier que le message est parti : marquez-le après l’avoir envoyé.') }}</p>
        </section>
    @endif

    @if ($held)
        <p role="alert" class="mt-3 max-w-3xl rounded-xl border-2 border-epice bg-white p-3 text-sm font-semibold text-epice">{{ __('Un article vient d’un lot bloqué ou périmé : modifiez ou annulez la commande.') }}</p>
    @endif

    @if ($manager && in_array($statut, [OrderStatus::Pending, OrderStatus::Confirmed], true))
        <p class="mt-3 max-w-3xl"><a href="{{ route('staff.order.edit', $order->id) }}" class="bouton-secondaire">{{ __('Modifier la commande') }}</a></p>
    @endif

    <section class="bloc mt-4 max-w-3xl bg-white" aria-labelledby="titre-client">
        <h2 id="titre-client" class="font-bold">{{ ['delivery' => __('Client et livraison'), 'shipping' => __('Client et expédition'), 'pickup' => __('Client et retrait')][$order->fulfillment_method] }}</h2>
        <dl class="mt-2 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
            <div><dt class="inline text-neutral-600">{{ __('Nom :') }}</dt> <dd class="inline">{{ $order->first_name }} {{ $order->last_name }}</dd></div>
            <div><dt class="inline text-neutral-600">{{ __('WhatsApp :') }}</dt> <dd class="inline"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $order->whatsapp_phone) }}" class="underline">{{ $order->whatsapp_phone }}</a></dd></div>
            @if ($order->secondary_phone)<div><dt class="inline text-neutral-600">{{ __('2ᵉ numéro :') }}</dt> <dd class="inline">{{ $order->secondary_phone }}</dd></div>@endif
            @unless ($courier)<div><dt class="inline text-neutral-600">{{ __('Contact :') }}</dt> <dd class="inline break-all">{{ $order->contact }}</dd></div>@endunless
            @if ($expedition)
                <div><dt class="inline text-neutral-600">{{ __('Ville :') }}</dt> <dd class="inline">{{ $order->city }}</dd></div>
                <div><dt class="inline text-neutral-600">{{ __('Quartier ou agence :') }}</dt> <dd class="inline">{{ $order->neighborhood }}</dd></div>
                <div><dt class="inline text-neutral-600">{{ __('Destination :') }}</dt> <dd class="inline">{{ $order->delivery_zone_name }}</dd></div>
            @elseif ($livraison)
                <div><dt class="inline text-neutral-600">{{ __('Quartier :') }}</dt> <dd class="inline">{{ $order->neighborhood }}, {{ $order->city }}</dd></div>
                <div><dt class="inline text-neutral-600">{{ __('Repère :') }}</dt> <dd class="inline">{{ $order->landmark }}</dd></div>
                <div><dt class="inline text-neutral-600">{{ __('Zone :') }}</dt> <dd class="inline">{{ $order->delivery_zone_name }}</dd></div>
            @else
                <div><dt class="inline text-neutral-600">{{ __('Point de retrait :') }}</dt> <dd class="inline">{{ $order->pickup_name }}, {{ $order->pickup_address }}</dd></div>
            @endif
        </dl>
        @if ($order->note)<p class="mt-2 whitespace-pre-line rounded-lg bg-creme p-2 text-sm">{{ __('Note :') }} {{ $order->note }}</p>@endif
        @if ($facturation && ! $courier)
            <p class="mt-2 text-sm text-neutral-600">{{ __('Facturation :') }} {{ implode(', ', array_filter($facturation)) }}</p>
        @endif
        @if ($order->user_id === null && $statut === OrderStatus::Pending)
            <p class="mt-2 rounded-lg border border-epice p-2 text-sm font-semibold text-epice">{{ __('Commande sans compte : vérifiez avec le client, par appel ou WhatsApp, avant de la confirmer.') }}</p>
        @endif
        @unless ($courier)
            <a href="{{ OrderMessage::whatsappLink($order->whatsapp_phone, OrderMessage::toCustomer($order)) }}" target="_blank" rel="noopener noreferrer" class="bouton-secondaire mt-3">{{ __('Écrire au client sur WhatsApp') }}</a>
            <p class="mt-1 text-xs text-neutral-600">{{ __('Un message est préparé selon l’état de la commande. Rien n’est envoyé sans vous.') }}</p>
        @else
            <div class="mt-3 flex flex-wrap gap-2">
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $order->whatsapp_phone) }}" class="bouton-principal">{{ __('Appeler') }}</a>
                <a href="{{ OrderMessage::whatsappLink($order->whatsapp_phone, "Bonjour $order->first_name, je suis le livreur de Gaby Business & Services pour votre commande n° $order->number.") }}" target="_blank" rel="noopener noreferrer" class="bouton-secondaire">WhatsApp</a>
            </div>
        @endunless
    </section>

    <section class="bloc mt-4 max-w-3xl bg-white" aria-labelledby="titre-articles">
        <h2 id="titre-articles" class="font-bold">{{ __('Articles') }}</h2>
        <ul class="mt-2 divide-y divide-neutral-200 text-sm">
            @foreach ($items as $item)
                <li class="flex justify-between gap-3 py-2">
                    <span>{{ $item->quantity }} × {{ $item->product_name }}@if ($item->variant_label !== 'Standard') ({{ $item->variant_label }})@endif
                        <span class="block text-xs text-neutral-600">{{ __(':prix l’unité', ['prix' => Money::fcfa((int) $item->unit_price)]) }}</span>
                        @foreach ($itemLots->get($item->id, collect()) as $lot)
                            <span class="block text-xs font-semibold">{{ __('Lot :n', ['n' => $lot->lot_number]) }} × {{ $lot->quantity }} · {{ __('Péremption :') }} {{ date('d/m/Y', strtotime($lot->expires_on)) }}@if ($lot->blocked_at) · <span class="text-epice">{{ __('Bloqué') }}</span>@endif</span>
                        @endforeach</span>
                    <span class="shrink-0">{{ Money::fcfa((int) $item->total) }}</span>
                </li>
            @endforeach
        </ul>
        <dl class="mt-2 space-y-1 border-t border-neutral-200 pt-2 text-sm">
            @if ((int) $order->discount_amount > 0)<div class="flex justify-between text-vert"><dt>{{ __('Réduction') }} ({{ $order->discount_code }})</dt><dd>−{{ Money::fcfa((int) $order->discount_amount) }}</dd></div>@endif
            <div class="flex justify-between"><dt>{{ $expedition ? __('Expédition') : __('Livraison') }}</dt><dd>{{ (int) $order->delivery_fee === 0 ? __('GRATUIT') : Money::fcfa((int) $order->delivery_fee) }}</dd></div>
            <div class="flex justify-between font-bold"><dt>{{ __('Total') }}</dt><dd>{{ Money::fcfa((int) $order->total) }}</dd></div>
            @unless ($courier)<div class="flex justify-between"><dt>{{ __('Déjà encaissé') }}</dt><dd>{{ Money::fcfa((int) $order->amount_paid) }}</dd></div>@endunless
            <div class="flex justify-between text-base font-bold {{ $solde < 0 ? 'text-epice' : 'text-vert' }}"><dt>{{ $solde < 0 ? __('À rembourser') : __('Reste à encaisser') }}</dt><dd>{{ Money::fcfa(abs($solde)) }}</dd></div>
        </dl>
        <p class="mt-1 text-xs text-neutral-600">{{ __('Paiement choisi :') }} {{ OrderMessage::paymentChoice($order) }}.</p>
    </section>

    @if ($livraison && ! $courier && in_array($statut, [OrderStatus::Confirmed, OrderStatus::Delivering], true))
        <section class="bloc mt-4 max-w-3xl bg-white" aria-labelledby="titre-livreur">
            <h2 id="titre-livreur" class="font-bold">{{ __('Livreur') }}{{ $nomLivreur ? " : $nomLivreur" : '' }}</h2>
            @if ($couriers->isEmpty())
                <p class="mt-1 text-sm text-neutral-600">{{ __('Aucun compte livreur actif. Il en faut un pour passer la commande « en livraison ».') }}</p>
            @else
                <form method="post" action="{{ route('staff.order.courier', $order->id) }}" class="mt-2 flex flex-wrap items-end gap-2">
                    @csrf
                    <label class="flex-1 text-sm">{{ __('Choisir') }}
                        <select name="livreur" class="saisie">
                            @foreach ($couriers as $c)<option value="{{ $c->id }}" @selected($c->id === $order->courier_id)>{{ $c->name }}</option>@endforeach
                        </select>
                    </label>
                    <label class="text-sm">{{ __('Date prévue') }}
                        <input type="date" name="date" value="{{ old('date', $order->delivery_date ?? now('Africa/Douala')->format('Y-m-d')) }}" min="{{ now('Africa/Douala')->format('Y-m-d') }}" class="saisie">
                    </label>
                    <button class="bouton-secondaire">{{ __('Enregistrer la livraison') }}</button>
                </form>
            @endif
        </section>
    @endif

    @if ($livraison && $order->delivery_date && in_array($statut, [OrderStatus::Confirmed, OrderStatus::Delivering], true))
        <p class="mt-3 max-w-3xl text-sm font-semibold">{{ __('Livraison prévue le :date', ['date' => date('d/m/Y', strtotime($order->delivery_date))]) }}</p>
    @endif

    @if ($livraison && $attempts->isNotEmpty())
        <section class="bloc mt-4 max-w-3xl bg-white" aria-labelledby="titre-echecs">
            <h2 id="titre-echecs" class="font-bold">{{ __('Échecs de livraison') }} ({{ $attempts->count() }})</h2>
            <ul class="mt-2 space-y-1 text-sm">
                @foreach ($attempts as $a)
                    <li>{{ $heure($a->created_at) }} · {{ __(\App\Domain\Delivery\RecordAttempt::RESULTS[$a->result] ?? $a->result) }}@if ($a->reason) · « {{ $a->reason }} »@endif · {{ $a->author }}</li>
                @endforeach
            </ul>
            @if ($statut === OrderStatus::Delivering && $attempts->where('result', 'absent')->count() >= \App\Domain\Delivery\RecordAttempt::ABSENCES_BEFORE_DECISION)
                <p class="mt-2 rounded-lg border border-epice p-2 text-sm font-semibold text-epice">{{ __('Deux absences : le gérant ou le propriétaire décide d’annuler ou non. Rien n’est annulé automatiquement.') }}</p>
            @endif
        </section>
    @endif

    @if ($livraison && $statut === OrderStatus::Delivering)
        <details class="bloc mt-4 max-w-3xl bg-white">
            <summary class="cursor-pointer font-semibold text-epice">{{ __('La livraison a échoué') }}</summary>
            <form method="post" action="{{ route('staff.order.attempt', $order->id) }}" class="mt-3 space-y-2">
                @csrf
                <input type="hidden" name="echecs" value="{{ $attempts->count() }}">
                <label class="block text-sm">{{ __('Résultat') }}
                    <select name="resultat" class="saisie">
                        @foreach (\App\Domain\Delivery\RecordAttempt::RESULTS as $cle => $libelle)<option value="{{ $cle }}" @selected(old('resultat') === $cle)>{{ __($libelle) }}</option>@endforeach
                    </select>
                </label>
                <label class="block text-sm">{{ __('Motif (obligatoire sauf pour une absence)') }}<input name="motif" maxlength="500" value="{{ old('motif') }}" class="saisie"></label>
                <button class="bouton-secondaire">{{ __('Noter l’échec') }}</button>
                <p class="text-xs text-neutral-600">{{ __('La commande reste « en livraison » et le stock ne change pas.') }}</p>
            </form>
        </details>
    @endif

    @if ($expedition && $solde > 0 && $statut === OrderStatus::Confirmed)
        <p class="mt-4 max-w-3xl rounded-xl border border-epice bg-white p-3 text-sm font-semibold text-epice">{{ __('Expédition à payer d’avance : enregistrez le paiement complet (:montant restants) avant de marquer « expédiée ».', ['montant' => Money::fcfa($solde)]) }}</p>
    @endif

    @if ($etapes)
        <section class="mt-4 flex max-w-3xl flex-wrap gap-2" aria-label="{{ __('Étape suivante') }}">
            @foreach ($etapes as $vers)
                <form method="post" action="{{ route('staff.order.status', $order->id) }}">
                    @csrf
                    <input type="hidden" name="statut" value="{{ $vers->value }}">
                    @if ($courier && $vers === OrderStatus::Delivered && $solde > 0)
                        <fieldset class="bloc mb-2 bg-white">
                            <legend class="font-bold">{{ __('Ce que vous avez reçu') }}</legend>
                            <label class="block text-sm">{{ __('Somme reçue (FCFA), 0 si rien') }}<input name="montant" inputmode="numeric" value="{{ old('montant', $solde) }}" class="saisie" required></label>
                            <label class="mt-2 block text-sm">{{ __('Moyen') }}
                                <select name="moyen" class="saisie">@foreach ($moyens as $cle => $libelle)<option value="{{ $cle }}" @selected(old('moyen') === $cle)>{{ $libelle }}</option>@endforeach</select>
                            </label>
                        </fieldset>
                    @endif
                    <button class="bouton-principal">{{ $libelles[$vers->value] }}</button>
                </form>
            @endforeach
        </section>
    @endif

    @if ($manager)
        <section class="bloc mt-4 max-w-3xl bg-white" aria-labelledby="titre-paiement">
            <h2 id="titre-paiement" class="font-bold">{{ __('Paiements') }}</h2>
            <p class="mt-1 text-sm text-neutral-600">{{ __('Notez ce que vous avez') }} <strong>{{ __('réellement reçu ou rendu') }}</strong>. {{ __('Vérifiez sur votre compte : une capture d’écran du client ne suffit pas.') }}</p>
            @if ($payments->isNotEmpty())
                <ul class="mt-2 space-y-1 text-sm">
                    @foreach ($payments as $p)
                        <li>{{ $heure($p->created_at) }} · <strong>{{ $p->amount < 0 ? __('Remboursement') : __('Encaissement') }} {{ Money::fcfa(abs((int) $p->amount)) }}</strong> · {{ $nomMoyen[$p->method] ?? $p->method }}@if ($p->reference) · {{ __('réf.') }} {{ $p->reference }}@endif · {{ $p->author }} · <a href="{{ route('receipt', $p->id) }}" class="underline">{{ __('Reçu') }}</a></li>
                    @endforeach
                </ul>
            @endif
            <form method="post" action="{{ route('staff.order.payment', $order->id) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
                @csrf
                {{-- Un nouvel identifiant à chaque affichage : un double appui ne compte qu'une fois. --}}
                <input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                <label class="text-sm">{{ __('Opération') }}
                    <select name="sens" class="saisie">
                        <option value="encaissement">{{ __('Encaissement') }}</option>
                        <option value="remboursement" @selected(old('sens') === 'remboursement')>{{ __('Remboursement') }}</option>
                    </select>
                </label>
                <label class="text-sm">{{ __('Montant (FCFA)') }}<input name="montant" inputmode="numeric" value="{{ old('montant') }}" class="saisie" required></label>
                <label class="text-sm">{{ __('Moyen') }}
                    <select name="moyen" class="saisie">
                        @foreach (array_keys(config('shop.payment_methods')) as $m)<option value="{{ $m }}" @selected(old('moyen') === $m)>{{ $moyens[$m] ?? $m }}</option>@endforeach
                    </select>
                </label>
                <label class="text-sm">{{ __('Référence (obligatoire pour Mobile Money)') }}<input name="reference" maxlength="120" value="{{ old('reference') }}" class="saisie"></label>
                <div class="sm:col-span-2"><button class="bouton-secondaire">{{ __('Enregistrer l’écriture') }}</button></div>
            </form>
        </section>

        @if ($statut->canBecome(OrderStatus::Cancelled, $order->fulfillment_method))
            <details class="bloc mt-4 max-w-3xl bg-white">
                <summary class="cursor-pointer font-semibold text-epice">{{ __('Annuler la commande') }}</summary>
                <form method="post" action="{{ route('staff.order.cancel', $order->id) }}" class="mt-3">
                    @csrf
                    <p class="text-sm text-neutral-600">{{ __('Le stock est remis en vente. Aucun remboursement n’est fait automatiquement.') }}</p>
                    <label class="mt-2 block text-sm">{{ __('Motif') }}<textarea name="motif" rows="3" maxlength="1000" class="saisie" required>{{ old('motif') }}</textarea></label>
                    @if ($statut === OrderStatus::Delivering)
                        <label class="mt-2 flex gap-2 text-sm"><input type="checkbox" name="marchandise_revenue" value="1" class="mt-1 size-4 accent-vert"> {{ __('La marchandise est revenue à la boutique.') }}</label>
                    @endif
                    <button class="bouton-secondaire mt-3">{{ __('Confirmer l’annulation') }}</button>
                </form>
            </details>
        @endif
    @endif

    @unless ($courier)
        <x-equipe-retours :order="$order" :items="$items" :returns="$returns" :taken="$taken" :manager="$manager" :targets="$targets"/>
    @endunless

    @if ($events->isNotEmpty())
        <section class="mt-6 max-w-3xl" aria-labelledby="titre-historique">
            <h2 id="titre-historique" class="font-bold">{{ __('Historique') }}</h2>
            <ul class="mt-2 space-y-1 text-sm text-neutral-700">
                @foreach ($events as $e)
                    <li>{{ $heure($e->created_at) }} ·
                        @if ($e->type === 'status') {{ OrderStatus::from($e->to_status)->label($order->fulfillment_method) }}@elseif ($e->type === 'courier') {{ __('Livreur attribué') }} @elseif ($e->type === 'informed') {{ __('Client prévenu') }} @elseif ($e->type === 'attempt') {{ __('Échec de livraison') }} @elseif ($e->type === 'schedule') {{ __('Date de livraison changée') }} @elseif ($e->type === 'return_opened') {{ __('Retour demandé') }} @elseif ($e->type === 'return') {{ __('Retour') }} · {{ __(\App\Domain\Returns\ProcessReturn::STATUSES[json_decode((string) $e->details, true)['status'] ?? 'requested']) }} @elseif ($e->type === 'update') @php $details = json_decode((string) $e->details, true); @endphp {{ __('Commande modifiée') }} ({{ Money::fcfa((int) ($details['before']['total'] ?? 0)) }} → {{ Money::fcfa((int) ($details['after']['total'] ?? 0)) }}) @else {{ $e->type }} @endif
                        · {{ $e->author ?? __('automatique') }}@if ($e->reason) · « {{ $e->reason }} »@endif</li>
                @endforeach
            </ul>
        </section>
    @endif
</x-equipe>
