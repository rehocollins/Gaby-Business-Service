@props(['order', 'items', 'returns', 'taken', 'manager', 'targets'])

@php
    use App\Domain\Payments\Balance;
    use App\Domain\Returns\ProcessReturn;
    use App\Support\Money;

    $nom = fn ($item) => $item->product_name.($item->variant_label === 'Standard' ? '' : " ($item->variant_label)");
    $service = app(ProcessReturn::class);
    $restant = $items->filter(fn ($i) => $i->quantity - (int) ($taken[$i->id] ?? 0) > 0);
    $aRendre = -Balance::of($order);
@endphp

@if ($returns->isNotEmpty() || $order->status === 'delivered')
    <section id="retours" class="bloc mt-4 max-w-3xl bg-white" aria-labelledby="titre-retours">
        <h2 id="titre-retours" class="font-bold">{{ __('Retours') }}</h2>

        @foreach ($returns as $r)
            <div class="mt-3 rounded-xl border border-neutral-200 p-3 text-sm">
                <p class="font-semibold">{{ $r->number }} · {{ __(ProcessReturn::STATUSES[$r->status]) }}</p>
                <p class="whitespace-pre-line">{{ __('Motif :') }} {{ $r->reason }}</p>
                @if ($r->decision_note)<p>{{ __('Décision :') }} {{ $r->decision_note }}</p>@endif
                <ul class="mt-1">
                    @foreach ($r->lines as $ligne)
                        <li>{{ $ligne->quantity }} × {{ $nom($ligne) }} · {{ __(ProcessReturn::REASON_TYPES[$ligne->reason_type]) }}@if ($ligne->condition) · {{ __(ProcessReturn::CONDITIONS[$ligne->condition]) }}@endif</li>
                    @endforeach
                </ul>
                @if ($r->status === 'received')
                    <p class="mt-1 font-semibold">{{ __('Montant rendu :') }} {{ Money::fcfa((int) $r->merchandise_amount + (int) $r->delivery_refund) }}@if ($r->delivery_refund) ({{ __('dont livraison') }} {{ Money::fcfa((int) $r->delivery_refund) }})@endif</p>
                @elseif ($r->status !== 'rejected')
                    <p class="mt-1 font-semibold">{{ __('Montant des articles, à annoncer au client :') }} {{ Money::fcfa($service->estimate($r->id)) }}</p>
                @endif

                @if ($manager && $r->status === 'approved')
                    <form method="post" action="{{ route('staff.return.receive', $r->id) }}" class="mt-3 space-y-2 border-t border-neutral-200 pt-2">
                        @csrf
                        <p class="font-semibold">{{ __('La marchandise est arrivée') }}</p>
                        @foreach ($r->lines as $ligne)
                            <label class="block">{{ $ligne->quantity }} × {{ $nom($ligne) }}
                                <select name="etat[{{ $ligne->id }}]" class="saisie">
                                    @foreach (ProcessReturn::CONDITIONS as $cle => $libelle)<option value="{{ $cle }}">{{ __($libelle) }}</option>@endforeach
                                </select>
                            </label>
                        @endforeach
                        <p class="text-xs text-neutral-600">{{ __('Seul un article revendable revient dans le stock en ligne. Dans le doute (aliment, cosmétique), laissez « Non revendable ».') }}</p>
                        @if ($order->delivery_fee > 0)
                            <label class="block">{{ __('Frais de livraison à rendre (facultatif, au plus :max)', ['max' => Money::fcfa((int) $order->delivery_fee)]) }}<input name="frais" inputmode="numeric" class="saisie"></label>
                            <label class="block">{{ __('Motif de ce geste') }}<input name="motif_frais" maxlength="500" class="saisie"></label>
                        @endif
                        <button class="bouton-principal">{{ __('Enregistrer la réception') }}</button>
                    </form>
                @endif
                @if ($manager && in_array($r->status, ['requested', 'approved'], true))
                    <form method="post" action="{{ route('staff.return.decide', $r->id) }}" class="mt-3 space-y-2 border-t border-neutral-200 pt-2">
                        @csrf
                        <label class="block">{{ __('Motif de la décision') }}<input name="note" maxlength="1000" class="saisie" required></label>
                        <div class="flex flex-wrap gap-2">
                            @if ($r->status === 'requested')<button name="decision" value="accepter" class="bouton-principal">{{ __('Accepter le retour') }}</button>@endif
                            <button name="decision" value="refuser" class="bouton-secondaire">{{ __('Refuser le retour') }}</button>
                        </div>
                    </form>
                @endif
            </div>
        @endforeach

        @if ($order->status === 'delivered' && $restant->isNotEmpty())
            <details class="mt-3">
                <summary class="cursor-pointer text-sm font-semibold text-vert">{{ __('Enregistrer un retour') }}</summary>
                <form method="post" action="{{ route('staff.return.open', $order->id) }}" class="mt-2 space-y-3 text-sm">
                    @csrf
                    <input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <p class="text-xs text-neutral-600">{{ __('Vos conditions : article abîmé, périmé ou différent de la commande, signalé sous 48 h.') }}</p>
                    @foreach ($restant as $item)
                        <fieldset class="rounded-xl bg-creme p-2">
                            <legend class="font-semibold">{{ $nom($item) }}</legend>
                            <label class="block">{{ __('Quantité rendue (au plus :n)', ['n' => $item->quantity - (int) ($taken[$item->id] ?? 0)]) }}<input name="rendre[{{ $item->id }}][quantite]" inputmode="numeric" value="0" class="saisie"></label>
                            <label class="mt-1 block">{{ __('Raison') }}
                                <select name="rendre[{{ $item->id }}][raison]" class="saisie">@foreach (ProcessReturn::REASON_TYPES as $cle => $libelle)<option value="{{ $cle }}">{{ __($libelle) }}</option>@endforeach</select>
                            </label>
                        </fieldset>
                    @endforeach
                    <label class="block">{{ __('Motif du retour') }}<textarea name="motif_retour" rows="2" maxlength="1000" class="saisie" required>{{ old('motif_retour') }}</textarea></label>
                    <button class="bouton-secondaire">{{ __('Enregistrer la demande') }}</button>
                </form>
            </details>
        @endif
    </section>
@endif

@if ($manager && $aRendre > 0 && $targets->isNotEmpty())
    <details class="bloc mt-4 max-w-3xl bg-white">
        <summary class="cursor-pointer font-semibold text-vert">{{ __('Reporter la somme à rembourser sur une autre commande') }}</summary>
        <form method="post" action="{{ route('staff.order.transfer', $order->id) }}" class="mt-3 space-y-2 text-sm">
            @csrf
            <input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
            @if ($order->user_id === null)<p class="font-semibold text-epice">{{ __('Sans compte : le numéro WhatsApp est le même, vérifiez que c’est bien la même personne.') }}</p>@endif
            <label class="block">{{ __('Vers la commande') }}
                <select name="vers" class="saisie">@foreach ($targets as $t)<option value="{{ $t->id }}">{{ $t->number }} · {{ __('Reste à payer :') }} {{ Money::fcfa(Balance::of($t)) }}</option>@endforeach</select>
            </label>
            <label class="block">{{ __('Montant (FCFA)') }}<input name="montant_report" inputmode="numeric" value="{{ min($aRendre, Balance::of($targets->first())) }}" class="saisie" required></label>
            <button class="bouton-secondaire">{{ __('Reporter') }}</button>
        </form>
    </details>
@endif
