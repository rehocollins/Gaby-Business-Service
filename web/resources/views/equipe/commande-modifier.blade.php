@php
    use App\Domain\Orders\OrderStatus;
    use App\Support\Money;

    $mode = old('fulfillment_method', $order->fulfillment_method);
    $valeur = fn (string $champ) => old($champ, $order->$champ);
    $champs = [
        'first_name' => [__('Prénom'), 100], 'last_name' => [__('Nom'), 100], 'whatsapp_phone' => [__('Numéro WhatsApp'), 32],
        'secondary_phone' => [__('2ᵉ numéro (facultatif)'), 32], 'contact' => [__('Contact (téléphone ou e-mail)'), 191],
    ];
    $detail = fn (array $ligne) => $ligne['quantity'].' × '.$ligne['name'].($ligne['variant'] === 'Standard' ? '' : " ({$ligne['variant']})").' · '.Money::fcfa($ligne['unit_price'] * $ligne['quantity']);
@endphp

<x-equipe :titre="__('Modifier la commande :numero', ['numero' => $order->number])">
    <p class="mt-1 text-sm"><a href="{{ route('staff.order', $order->id) }}" class="underline">← {{ __('Retour à la commande') }}</a></p>
    <p class="mt-3 max-w-2xl rounded-xl bg-creme p-3 text-sm">{{ __('Modifiez seulement après accord du client. Les articles gardés conservent leurs prix du jour de la commande ; un article ajouté prend le prix d’aujourd’hui. Le délai de 48 h ne recommence pas.') }}</p>

    <form method="post" action="{{ route('staff.order.update', $order->id) }}" class="mt-4 max-w-2xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="version" value="{{ $version }}">

        <fieldset class="bloc bg-white">
            <legend class="font-bold">{{ __('Articles') }}</legend>
            <p class="text-xs text-neutral-600">{{ __('Mettez 0 pour retirer un article. Pour le remplacer : 0, puis ajoutez l’autre.') }}</p>
            @foreach ($items as $item)
                <label class="mt-2 flex items-center justify-between gap-3 text-sm">
                    <span>{{ $item->product_name }}@if ($item->variant_label !== 'Standard') ({{ $item->variant_label }})@endif</span>
                    <input type="number" inputmode="numeric" min="0" name="lines[{{ $item->variant_id }}]" value="{{ old("lines.$item->variant_id", $item->quantity) }}" class="w-24 rounded-xl border border-neutral-300 bg-white p-2 text-right">
                </label>
            @endforeach
            <p class="mt-4 text-sm font-semibold">{{ __('Ajouter des articles') }}</p>
            @foreach (range(0, 2) as $rang)
                <div class="mt-2 flex gap-2">
                    <label class="min-w-0 flex-1"><span class="sr-only">{{ __('Article à ajouter :n', ['n' => $rang + 1]) }}</span>
                        <select name="add_variant[{{ $rang }}]" class="w-full rounded-xl border border-neutral-300 bg-white p-2 text-sm">
                            <option value="">—</option>
                            @foreach ($variants as $v)
                                <option value="{{ $v->id }}" @selected((string) old("add_variant.$rang") === (string) $v->id)>{{ $v->name }}{{ $v->label === 'Standard' ? '' : " ($v->label)" }} · {{ Money::fcfa((int) $v->price) }} · {{ __('stock :n', ['n' => $v->stock]) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label><span class="sr-only">{{ __('Quantité à ajouter :n', ['n' => $rang + 1]) }}</span>
                        <input type="number" inputmode="numeric" min="1" name="add_quantity[{{ $rang }}]" value="{{ old("add_quantity.$rang") }}" placeholder="{{ __('Qté') }}" class="w-20 rounded-xl border border-neutral-300 bg-white p-2 text-right text-sm">
                    </label>
                </div>
            @endforeach
        </fieldset>

        <fieldset class="bloc bg-white">
            <legend class="font-bold">{{ __('Réception') }}</legend>
            <div class="flex flex-wrap gap-4 text-sm">
                @foreach (['delivery' => __('Livraison à Yaoundé'), 'shipping' => __('Expédition'), 'pickup' => __('Retrait')] as $cle => $libelle)
                    <label class="flex items-center gap-2"><input type="radio" name="fulfillment_method" value="{{ $cle }}" @checked($mode === $cle) class="size-4 accent-vert"> {{ $libelle }}</label>
                @endforeach
            </div>
            <label class="mt-3 block text-sm font-semibold">{{ __('Zone ou destination (livraison et expédition)') }}
                <select name="delivery_zone_id" class="saisie font-normal">
                    @if ($order->delivery_zone_id && ! $zones->contains('id', $order->delivery_zone_id))
                        <option value="{{ $order->delivery_zone_id }}" selected>{{ $order->delivery_zone_name }}</option>
                    @endif
                    @foreach ($zones as $zone)
                        <option value="{{ $zone->id }}" @selected((string) old('delivery_zone_id', $order->delivery_zone_id) === (string) $zone->id)>{{ $zone->kind === 'shipping' ? __('Expédition') : __('Livraison') }} · {{ $zone->name }} · {{ Money::fcfa((int) $zone->fee) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="mt-3 block text-sm font-semibold">{{ __('Quartier ou agence') }}<input name="neighborhood" maxlength="120" value="{{ $valeur('neighborhood') }}" class="saisie font-normal"></label>
            <label class="mt-3 block text-sm font-semibold">{{ __('Point de repère (livraison)') }}<input name="landmark" maxlength="255" value="{{ $valeur('landmark') }}" class="saisie font-normal"></label>
            <label class="mt-3 block text-sm font-semibold">{{ __('Ville (expédition vers une autre ville)') }}<input name="destination_city" maxlength="60" value="{{ old('destination_city', $order->fulfillment_method === 'shipping' ? $order->city : '') }}" class="saisie font-normal"></label>
            @if ($pickups->isNotEmpty() || $order->pickup_location_id)
                <label class="mt-3 block text-sm font-semibold">{{ __('Point de retrait (retrait)') }}
                    <select name="pickup_location_id" class="saisie font-normal">
                        @if ($order->pickup_location_id && ! $pickups->contains('id', $order->pickup_location_id))
                            <option value="{{ $order->pickup_location_id }}" selected>{{ $order->pickup_name }}</option>
                        @endif
                        @foreach ($pickups as $point)
                            <option value="{{ $point->id }}" @selected((string) old('pickup_location_id', $order->pickup_location_id) === (string) $point->id)>{{ $point->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <label class="mt-3 block text-sm font-semibold">{{ __('Paiement') }}
                <select name="payment_choice" class="saisie font-normal">
                    <option value="on_delivery" @selected($valeur('payment_choice') === 'on_delivery')>{{ __('À la livraison ou au retrait') }}</option>
                    <option value="advance" @selected($valeur('payment_choice') === 'advance')>{{ __('D’avance (obligatoire pour une expédition)') }}</option>
                </select>
            </label>
        </fieldset>

        <fieldset class="bloc bg-white">
            <legend class="font-bold">{{ __('Client') }}</legend>
            @foreach ($champs as $champ => [$libelle, $taille])
                <label class="mt-2 block text-sm font-semibold">{{ $libelle }}<input name="{{ $champ }}" maxlength="{{ $taille }}" value="{{ $valeur($champ) }}" class="saisie font-normal"></label>
            @endforeach
            <label class="mt-2 block text-sm font-semibold">{{ __('Note (facultatif)') }}<textarea name="note" rows="2" maxlength="1000" class="saisie font-normal">{{ $valeur('note') }}</textarea></label>
        </fieldset>

        <button name="action" value="calculer" class="bouton-secondaire w-full">{{ __('Voir le nouveau total') }}</button>

        @if ($result)
            @php ['before' => $avant, 'after' => $apres] = $result; $solde = $apres['total'] - (int) $order->amount_paid; @endphp
            <section class="bloc border-2 border-or bg-white" aria-labelledby="titre-resultat" role="status">
                <h2 id="titre-resultat" class="font-bold">{{ __('Nouveau total (rien n’est encore enregistré)') }}</h2>
                <ul class="mt-2 text-sm">
                    @foreach ($apres['items'] as $ligne)<li>{{ $detail($ligne) }}</li>@endforeach
                </ul>
                <p class="mt-2 text-sm">{{ __('Livraison ou expédition :') }} {{ Money::fcfa($apres['delivery_fee']) }}</p>
                <p class="mt-1 font-bold">{{ __('Total :') }} {{ Money::fcfa($avant['total']) }} → {{ Money::fcfa($apres['total']) }}</p>
                @if ((int) $order->amount_paid > 0)
                    <p class="mt-1 text-sm font-semibold {{ $solde < 0 ? 'text-epice' : '' }}">{{ $solde < 0 ? __('À rembourser :') : __('Reste à encaisser :') }} {{ Money::fcfa(abs($solde)) }}</p>
                @endif
                <input type="hidden" name="expected_total" value="{{ $apres['total'] }}">
                <label class="mt-3 block text-sm font-semibold">{{ __('Motif de la modification') }}<textarea name="reason" rows="2" maxlength="1000" class="saisie font-normal">{{ old('reason') }}</textarea></label>
                <label class="mt-2 flex items-start gap-2 text-sm"><input type="checkbox" name="customer_agreed" value="1" class="mt-1 size-4 accent-vert"> {{ __('Le client est d’accord avec ce nouveau total.') }}</label>
                <button name="action" value="enregistrer" class="bouton-principal mt-3 w-full">{{ __('Enregistrer la modification') }}</button>
            </section>
        @endif
    </form>
</x-equipe>
