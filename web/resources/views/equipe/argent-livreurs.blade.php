@php
    use App\Domain\Delivery\CourierCash;
    use App\Domain\Orders\OrderExport;
    use App\Support\Money;

    $moyens = ['cash' => __('Espèces'), 'orange_money' => __('Orange Money'), 'mtn_momo' => __('MTN MoMo')];
@endphp

<x-equipe :titre="__('Argent des livreurs')">
    <p class="mt-2 max-w-2xl text-sm text-neutral-600">{{ __('Ce qu’un livreur déclare n’est pas encore un paiement. Vérifiez l’argent reçu (en main propre ou sur le compte de la boutique), puis validez.') }}</p>

    <h2 class="mt-5 font-bold">{{ __('À vérifier') }} ({{ $pending->count() }})</h2>
    <ul class="mt-2 max-w-2xl space-y-3">
        @forelse ($pending as $c)
            <li class="bloc bg-white">
                <p class="text-sm"><a href="{{ route('staff.order', $c->order_id) }}" class="font-bold text-vert underline">{{ $c->number }}</a> · {{ $c->courier }} · {{ OrderExport::localTime($c->declared_at)->format(__('d/m à H:i')) }}</p>
                <p class="mt-1 text-sm">{{ __('À encaisser :') }} {{ Money::fcfa((int) $c->due_amount) }} · <strong>{{ __('Déclaré :') }} {{ Money::fcfa((int) $c->declared_amount) }}</strong>@if ($c->method) ({{ $moyens[$c->method] ?? $c->method }})@endif</p>
                <form method="post" action="{{ route('staff.cash.validate', $c->id) }}" class="mt-3 grid gap-2 sm:grid-cols-2">
                    @csrf
                    <label class="text-sm">{{ __('Somme réellement reçue (FCFA)') }}<input name="recu" inputmode="numeric" value="{{ $c->declared_amount }}" class="saisie" required></label>
                    <label class="text-sm">{{ __('Moyen') }}
                        <select name="moyen" class="saisie">
                            @foreach ($moyens as $cle => $libelle)<option value="{{ $cle }}" @selected($c->method === $cle)>{{ $libelle }}</option>@endforeach
                        </select>
                    </label>
                    <label class="text-sm">{{ __('Référence (obligatoire pour Mobile Money)') }}<input name="reference" maxlength="120" class="saisie"></label>
                    <label class="text-sm">{{ __('Explication d’un écart') }}<input name="ecart" maxlength="500" class="saisie"></label>
                    <div class="sm:col-span-2"><button class="bouton-principal">{{ __('Valider') }}</button></div>
                </form>
            </li>
        @empty
            <li class="rounded-xl border border-dashed border-neutral-300 bg-white p-4 text-sm text-neutral-600">{{ __('Rien à vérifier.') }}</li>
        @endforelse
    </ul>

    <h2 class="mt-6 font-bold">{{ __('Récapitulatif par livreur et par jour (:n derniers jours)', ['n' => CourierCash::SUMMARY_DAYS]) }}</h2>
    <ul class="mt-2 max-w-2xl space-y-3">
        @forelse ($summary as $jour)
            <li class="bloc bg-white text-sm">
                <p class="font-bold">{{ \Carbon\CarbonImmutable::parse($jour['day'])->format('d/m/Y') }} · {{ $jour['courier'] }} <span class="font-normal text-neutral-600">({{ __(':n livraisons', ['n' => $jour['count']]) }})</span></p>
                <dl class="mt-1 grid grid-cols-2 gap-x-3">
                    <dt>{{ __('À encaisser') }}</dt><dd class="text-right">{{ Money::fcfa($jour['due']) }}</dd>
                    <dt>{{ __('Déclaré') }}</dt><dd class="text-right">{{ Money::fcfa($jour['declared']) }}</dd>
                    <dt>{{ __('Validé') }}</dt><dd class="text-right">{{ Money::fcfa($jour['received']) }}</dd>
                    <dt>{{ __('Écart') }}</dt><dd class="text-right {{ $jour['gap'] !== 0 ? 'font-bold text-epice' : '' }}">{{ ($jour['gap'] > 0 ? '+' : ($jour['gap'] < 0 ? '−' : '')).Money::fcfa(abs($jour['gap'])) }}</dd>
                    <dt>{{ __('Pas encore remis') }}</dt><dd class="text-right {{ $jour['waiting'] > 0 ? 'font-bold' : '' }}">{{ Money::fcfa($jour['waiting']) }}</dd>
                </dl>
            </li>
        @empty
            <li class="text-sm text-neutral-600">{{ __('Aucune déclaration sur cette période.') }}</li>
        @endforelse
    </ul>
</x-equipe>
