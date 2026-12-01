@php
    use App\Domain\Orders\OrderStatus;
    use App\Domain\Orders\StaffOrders;
    use App\Domain\Payments\Balance;
    use App\Domain\Staff\Role;
    use App\Support\Money;

    $heure = fn (string $date) => \Illuminate\Support\Carbon::parse($date, 'UTC')->timezone('Africa/Douala')->format('d/m à H:i');
    $livreur = $role === Role::Courier;
    $onglets = [StaffOrders::OPEN => ['À traiter', array_sum(array_diff_key($counts, ['delivered' => 0, 'cancelled' => 0]))]];
    foreach (OrderStatus::cases() as $cas) {
        $onglets[$cas->value] = [$cas->label(), $counts[$cas->value] ?? 0];
    }
    $onglets[StaffOrders::ALL] = ['Toutes', array_sum($counts)];
@endphp

<x-equipe titre="{{ $livreur ? 'Mes livraisons' : 'Commandes' }}">
    @unless ($livreur)
        <nav aria-label="Filtrer les commandes" class="mt-4 flex flex-wrap gap-2 text-sm">
            @foreach ($onglets as $cle => [$libelle, $nombre])
                <a href="{{ route('staff.orders', ['etat' => $cle]) }}" @if ($cle === $filter) aria-current="page" @endif
                   class="rounded-full border px-3 py-1.5 {{ $cle === $filter ? 'border-vert bg-vert text-white' : 'border-neutral-300 bg-white' }}">{{ $libelle }} ({{ $nombre }})</a>
            @endforeach
        </nav>
    @endunless

    <ul class="mt-4 max-w-3xl space-y-3">
        @forelse ($orders as $order)
            <li>
                <a href="{{ route('staff.order', $order->id) }}" class="bloc block bg-white hover:border-vert">
                    <span class="flex flex-wrap items-center justify-between gap-2">
                        <strong class="text-vert">{{ $order->number }}</strong>
                        <span class="rounded-full bg-creme px-3 py-1 text-xs font-semibold text-vert">{{ OrderStatus::from($order->status)->label() }}</span>
                    </span>
                    <span class="mt-1 block text-sm">{{ $order->first_name }} {{ $order->last_name }} · {{ $order->fulfillment_method === 'delivery' ? "Livraison : $order->neighborhood" : "Retrait : $order->pickup_name" }}</span>
                    <span class="mt-1 block text-sm">
                        Total : <strong>{{ Money::fcfa((int) $order->total) }}</strong>
                        @if (Balance::of($order) > 0) · Reste à encaisser : {{ Money::fcfa(Balance::of($order)) }}
                        @elseif (Balance::of($order) < 0) · <strong class="text-epice">À rembourser : {{ Money::fcfa(-Balance::of($order)) }}</strong>
                        @endif
                    </span>
                    <span class="mt-1 block text-xs text-neutral-600">
                        Passée le {{ $heure($order->created_at) }}
                        @if ($order->status === 'pending' && $order->expires_at) · <strong>à confirmer avant le {{ $heure($order->expires_at) }}</strong>@endif
                    </span>
                </a>
            </li>
        @empty
            <li class="rounded-xl border border-dashed border-neutral-300 bg-white p-6 text-sm text-neutral-600">{{ $livreur ? 'Aucune livraison à faire.' : 'Aucune commande dans cette liste.' }}</li>
        @endforelse
    </ul>

    <div class="mt-4 max-w-3xl">{{ $orders->links() }}</div>

    @if (\App\Domain\Staff\Ability::ExportOrders->allows($role))
        <section class="bloc mt-6 max-w-3xl bg-white" aria-labelledby="titre-sauvegarde">
            <h2 id="titre-sauvegarde" class="font-bold">Garder une copie des commandes</h2>
            <p class="mt-1 text-sm text-neutral-600">Un fichier qui s’ouvre avec Excel, avec les articles, les montants et les coordonnées des clients. <strong>Gardez-le en lieu sûr et ne le partagez pas.</strong></p>
            <form method="get" action="{{ route('staff.orders.export') }}" class="mt-3 flex flex-wrap items-end gap-3">
                <label class="text-sm font-semibold">Période
                    <select name="periode" class="mt-1 block rounded-xl border border-neutral-300 bg-white p-3 text-sm font-normal">
                        <option value="30">30 derniers jours</option>
                        <option value="90">90 derniers jours</option>
                        <option value="tout" selected>Toutes les commandes</option>
                    </select>
                </label>
                <button class="bouton-principal">Télécharger les commandes</button>
            </form>
        </section>
    @endif
</x-equipe>
