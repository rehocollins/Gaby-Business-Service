@php
    use App\Http\Controllers\Staff\LotController;

    $aujourdhui = now('Africa/Douala')->format('Y-m-d');
    $alerte = now('Africa/Douala')->addDays((int) $product->min_days_before_expiry + LotController::ALERT_DAYS)->format('Y-m-d');
@endphp

<x-equipe :titre="__('Lots : :nom', ['nom' => $product->name])">
    <p class="mt-1 text-sm"><a href="{{ route('staff.stock') }}" class="underline">← {{ __('Stock') }}</a></p>

    @if (! $product->tracks_lots)
        <p class="mt-3 max-w-2xl text-sm text-neutral-600">{{ __('Ce produit a un stock simple. Activez le suivi pour un produit avec date de péremption : toutes les unités en stock doivent être réparties en lots, sans commande en cours.') }}</p>
        @if ($canAdjust)
            <form method="post" action="{{ route('staff.lots.enable', $product->id) }}" class="bloc mt-4 max-w-2xl space-y-3 bg-white text-sm">
                @csrf
                <label class="block font-semibold">{{ __('Ne plus vendre un lot quand il lui reste moins de (jours)') }}<input name="jours" inputmode="numeric" value="{{ old('jours', 30) }}" class="saisie font-normal"></label>
                @foreach ($variants as $v)
                    <fieldset class="rounded-xl bg-creme p-3">
                        <legend class="font-bold">{{ $v->label }} · {{ __(':n en stock', ['n' => $v->stock]) }}</legend>
                        @foreach (range(0, 2) as $r)
                            <div class="mt-2 grid grid-cols-3 gap-2">
                                <label>{{ __('Lot :n', ['n' => $r + 1]) }}<input name="lots[{{ $v->id }}][{{ $r }}][numero]" maxlength="60" value="{{ old("lots.$v->id.$r.numero") }}" class="saisie !p-2"></label>
                                <label>{{ __('Péremption') }}<input type="date" name="lots[{{ $v->id }}][{{ $r }}][date]" value="{{ old("lots.$v->id.$r.date") }}" class="saisie !p-2"></label>
                                <label>{{ __('Quantité') }}<input name="lots[{{ $v->id }}][{{ $r }}][quantite]" inputmode="numeric" value="{{ old("lots.$v->id.$r.quantite", $r === 0 && $v->stock > 0 ? $v->stock : '') }}" class="saisie !p-2"></label>
                            </div>
                        @endforeach
                    </fieldset>
                @endforeach
                <button class="bouton-principal">{{ __('Activer le suivi par lot') }}</button>
            </form>
        @endif
    @else
        @if ($canAdjust)
            <form method="post" action="{{ route('staff.lots.settings', $product->id) }}" class="bloc mt-3 flex max-w-2xl flex-wrap items-end gap-3 bg-white text-sm">
                @csrf
                @method('PUT')
                <label class="font-semibold">{{ __('Jours minimum avant la date pour vendre') }}<input name="jours" inputmode="numeric" value="{{ $product->min_days_before_expiry }}" class="saisie font-normal"></label>
                <button name="action" value="jours" class="bouton-secondaire">{{ __('Enregistrer') }}</button>
                <button name="action" value="arreter" class="text-sm font-semibold text-epice underline">{{ __('Arrêter le suivi') }}</button>
            </form>
        @endif

        @foreach ($variants as $v)
            <section class="mt-5 max-w-2xl">
                <h2 class="font-bold">{{ $v->label }} · {{ __(':n en vente', ['n' => $v->stock]) }}</h2>
                <ul class="mt-2 space-y-2">
                    @forelse ($lots->get($v->id, collect()) as $lot)
                        @php $enVente = $lot->blocked_at === null && $lot->expired_at === null; @endphp
                        <li class="bloc bg-white text-sm">
                            <p><strong>{{ $lot->lot_number }}</strong> · {{ __('Péremption :') }} {{ date('d/m/Y', strtotime($lot->expires_on)) }} · {{ __(':n unités', ['n' => $lot->quantity]) }}
                                @if ($lot->blocked_at) · <strong class="text-epice">{{ __('Bloqué') }}</strong> ({{ $lot->block_reason }})
                                @elseif ($lot->expired_at || $lot->expires_on < $aujourdhui) · <strong class="text-epice">{{ __('Sorti de la vente (date)') }}</strong>
                                @elseif ($lot->expires_on < $alerte) · <strong class="text-epice">{{ __('Bientôt à sa limite de vente') }}</strong>
                                @endif
                            </p>
                            @if ($canAdjust)
                                <p class="mt-1"><a href="{{ route('staff.lot.recall', $lot->id) }}" class="text-vert underline">{{ __('Commandes concernées') }}</a></p>
                                @if ($enVente)
                                    <form method="post" action="{{ route('staff.lot.update', $lot->id) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="attendu" value="{{ $lot->quantity }}">
                                        <label>{{ __('Quantité comptée') }}<input name="compte" inputmode="numeric" class="saisie !p-2"></label>
                                        <button name="action" value="compter" class="bouton-secondaire">{{ __('Corriger') }}</button>
                                    </form>
                                @endif
                                <form method="post" action="{{ route('staff.lot.update', $lot->id) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                    @csrf
                                    @method('PUT')
                                    <label class="min-w-0 flex-1">{{ __('Motif') }}<input name="motif" maxlength="500" class="saisie !p-2"></label>
                                    <button name="action" value="{{ $lot->blocked_at ? 'debloquer' : 'bloquer' }}" class="bouton-secondaire">{{ $lot->blocked_at ? __('Débloquer') : __('Bloquer le lot') }}</button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="text-sm text-neutral-600">{{ __('Aucun lot.') }}</li>
                    @endforelse
                </ul>
                @if ($canAdjust)
                    <form method="post" action="{{ route('staff.lots.receive', $v->id) }}" class="bloc mt-2 grid grid-cols-3 items-end gap-2 bg-white text-sm">
                        @csrf
                        <label>{{ __('Numéro de lot') }}<input name="numero" maxlength="60" class="saisie !p-2" required></label>
                        <label>{{ __('Péremption') }}<input type="date" name="date" class="saisie !p-2" required></label>
                        <label>{{ __('Quantité') }}<input name="quantite" inputmode="numeric" class="saisie !p-2" required></label>
                        <button class="bouton-secondaire col-span-3">{{ __('Ajouter au stock') }}</button>
                    </form>
                @endif
            </section>
        @endforeach
    @endif
</x-equipe>
