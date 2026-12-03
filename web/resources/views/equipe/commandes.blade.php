@php
    use App\Domain\Orders\OrderStatus;
    use App\Domain\Orders\StaffOrders;
    use App\Domain\Payments\Balance;
    use App\Domain\Staff\Role;
    use App\Support\Money;

    $heure = fn (string $date) => \Illuminate\Support\Carbon::parse($date, 'UTC')->timezone('Africa/Douala')->format(__('d/m à H:i'));
    $livreur = $role === Role::Courier;
    $onglets = [StaffOrders::OPEN => [__('À traiter'), array_sum(array_diff_key($counts, ['delivered' => 0, 'cancelled' => 0]))]];
    foreach (OrderStatus::cases() as $cas) {
        $onglets[$cas->value] = [$cas->label(), $counts[$cas->value] ?? 0];
    }
    $onglets[StaffOrders::ALL] = [__('Toutes'), array_sum($counts)];
    $onglets[StaffOrders::TO_INFORM] = [__('Clients à prévenir'), $toInform];
    $bientot = now()->addHours((int) config('shop.reminder_hours'))->toDateTimeString();
    // « À traiter » se lit comme un fil, étape par étape ; les autres listes restent d'un seul tenant.
    $groupes = $filter === StaffOrders::OPEN && ! $livreur
        ? collect(OrderStatus::cases())->mapWithKeys(fn (OrderStatus $cas) => [$cas->value => $orders->where('status', $cas->value)])
        : collect(['' => $orders->getCollection()]);
    $groupes = $groupes->filter(fn ($liste) => $liste->isNotEmpty());
@endphp

<x-equipe :titre="$livreur ? __('Mes livraisons') : __('Commandes')">
    @unless ($livreur)
        <nav aria-label="{{ __('Filtrer les commandes') }}" class="mt-4 flex flex-wrap gap-2 text-sm">
            @foreach ($onglets as $cle => [$libelle, $nombre])
                <a href="{{ route('staff.orders', ['etat' => $cle]) }}" @if ($cle === $filter) aria-current="page" @endif
                   class="rounded-full border px-3 py-1.5 {{ $cle === $filter ? 'border-vert bg-vert text-white' : 'border-neutral-300 bg-white' }}">{{ $libelle }} ({{ $nombre }})</a>
            @endforeach
        </nav>
    @endunless

    @if ($news)
        <x-alerte-commandes :latest="$news['latest']"/>
    @endif

    @forelse ($groupes as $etat => $liste)
    @if ($etat !== '')
        <h2 class="mt-6 max-w-3xl font-bold text-vert">{{ OrderStatus::from($etat)->label() }} <span class="font-normal text-neutral-600">({{ $counts[$etat] ?? $liste->count() }})</span></h2>
    @endif
    <ul class="mt-3 max-w-3xl space-y-3">
        @foreach ($liste as $order)
            @php $nouvelle = $depuis > 0 && $order->id > $depuis; @endphp
            <li @if ((int) $order->id === $arrivee) data-arrivee @endif @if ($nouvelle) data-nouvelle @endif>
                <a href="{{ route('staff.order', $order->id) }}" class="bloc block bg-white hover:border-vert">
                    <span class="flex flex-wrap items-center justify-between gap-2">
                        <strong class="text-vert">{{ $order->number }}</strong>
                        <span class="flex gap-2">
                            @if ($nouvelle)<span class="rounded-full bg-vert px-3 py-1 text-xs font-semibold text-white">{{ __('Nouvelle') }}</span>@endif
                            <span class="rounded-full bg-creme px-3 py-1 text-xs font-semibold text-vert">{{ OrderStatus::from($order->status)->label($order->fulfillment_method) }}</span>
                        </span>
                    </span>
                    <span class="mt-1 block text-sm">{{ $order->first_name }} {{ $order->last_name }} · {{ \App\Domain\Orders\OrderMessage::reception($order) }}</span>
                    <span class="mt-1 block text-sm">
                        {{ __('Total :') }} <strong>{{ Money::fcfa((int) $order->total) }}</strong>
                        @if (Balance::of($order) > 0) · {{ __('Reste à encaisser :') }} {{ Money::fcfa(Balance::of($order)) }}
                        @elseif (Balance::of($order) < 0) · <strong class="text-epice">{{ __('À rembourser :') }} {{ Money::fcfa(-Balance::of($order)) }}</strong>
                        @endif
                    </span>
                    <span class="mt-1 block text-xs text-neutral-600">
                        {{ __('Passée le') }} {{ $heure($order->created_at) }}
                        @if ($order->status === 'pending' && $order->expires_at) · <strong>{{ __('à confirmer avant le') }} {{ $heure($order->expires_at) }}</strong>@endif
                    </span>
                    @if ($order->status === 'pending' && $order->amount_paid == 0 && $order->expires_at && $order->expires_at <= $bientot)
                        <span class="mt-1 block text-xs font-bold text-epice">{{ __('Bientôt annulée : à confirmer maintenant.') }}</span>
                    @endif
                    @if ($order->delivery_date && in_array($order->status, ['confirmed', 'delivering'], true))
                        <span class="mt-1 block text-xs font-semibold">{{ __('Livraison prévue le :date', ['date' => date('d/m/Y', strtotime($order->delivery_date))]) }}</span>
                    @endif
                    @if ($order->status === 'delivering' && ($failures[$order->id] ?? 0) > 0)
                        <span class="mt-1 block text-xs font-bold text-epice">{{ __('Échecs de livraison') }} : {{ $failures[$order->id] }}</span>
                    @endif
                    @if ($livreur)
                        <span class="mt-1 block text-sm">{{ $order->neighborhood }} · {{ __('Repère :') }} {{ $order->landmark }}</span>
                    @endif
                    @if ($order->to_inform_event_id !== null && ! $livreur)
                        <span class="mt-1 inline-block rounded-full border border-or px-2 py-0.5 text-xs font-semibold">{{ __('Client à prévenir') }}</span>
                    @endif
                </a>
                @if ($livreur)
                    <a href="tel:{{ preg_replace('/[^0-9+]/', '', $order->whatsapp_phone) }}" class="bouton-secondaire mt-2">{{ __('Appeler') }} {{ $order->first_name }}</a>
                @elseif ($order->status === OrderStatus::Pending->value)
                    {{-- Confirmer sans ouvrir la fiche : le service revérifie le rôle et l'étape. --}}
                    <form method="post" action="{{ route('staff.order.status', $order->id) }}" class="mt-2">
                        @csrf
                        <input type="hidden" name="statut" value="{{ OrderStatus::Confirmed->value }}">
                        <button class="bouton-principal !py-2">{{ __('Confirmer la commande') }}</button>
                    </form>
                @endif
            </li>
        @endforeach
    </ul>
    @empty
        <p class="mt-4 max-w-3xl rounded-xl border border-dashed border-neutral-300 bg-white p-6 text-sm text-neutral-600">{{ $livreur ? __('Aucune livraison à faire.') : __('Aucune commande dans cette liste.') }}</p>
    @endforelse

    <div class="mt-4 max-w-3xl">{{ $orders->links() }}</div>

    @if (\App\Domain\Staff\Ability::ExportOrders->allows($role))
        <section class="bloc mt-6 max-w-3xl bg-white" aria-labelledby="titre-sauvegarde">
            <h2 id="titre-sauvegarde" class="font-bold">{{ __('Garder une copie des commandes') }}</h2>
            <p class="mt-1 text-sm text-neutral-600">{{ __('Un PDF avec le logo de la boutique : les commandes jour par jour, avec leurs dates, les articles, les montants et les coordonnées des clients.') }} <strong>{{ __('Gardez-le en lieu sûr et ne le partagez pas.') }}</strong></p>
            <form method="get" action="{{ route('staff.orders.export') }}" class="mt-3 flex flex-wrap items-end gap-3">
                <label class="text-sm font-semibold">{{ __('Période') }}
                    <select name="periode" class="mt-1 block rounded-xl border border-neutral-300 bg-white p-3 text-sm font-normal">
                        <option value="30">{{ __('30 derniers jours') }}</option>
                        <option value="90">{{ __('90 derniers jours') }}</option>
                        <option value="tout" selected>{{ __('Toutes les commandes') }}</option>
                    </select>
                </label>
                <fieldset class="w-full">
                    <legend class="text-sm font-semibold">{{ __('Ou entre deux dates (facultatif)') }}</legend>
                    <div class="mt-1 flex flex-wrap gap-3">
                        @foreach (['du' => __('Du'), 'au' => __('Au')] as $champ => $libelle)
                            <label class="text-sm">{{ $libelle }}
                                <input type="date" name="{{ $champ }}" value="{{ old($champ) }}" @error($champ) aria-invalid="true" aria-describedby="erreur-dates" @enderror class="mt-1 block rounded-xl border border-neutral-300 bg-white p-3 text-sm">
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                @if ($errors->hasAny(['du', 'au']))
                    <p id="erreur-dates" class="w-full text-sm font-semibold text-epice">{{ $errors->first('du') ?: $errors->first('au') }}</p>
                @endif
                <button class="bouton-principal">{{ __('Télécharger en PDF') }}</button>
            </form>
        </section>
    @endif
</x-equipe>
