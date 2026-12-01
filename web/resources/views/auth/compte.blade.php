@php use App\Support\Money; @endphp

<x-mise-en-page :titre="__('Mon compte')">
    <div class="conteneur py-10">
        <h1 class="text-2xl font-bold text-vert">{{ __('Mon compte') }}</h1>

        <div class="mt-4 grid items-start gap-8 lg:grid-cols-3">
            <div>
                <dl class="space-y-2 rounded-xl bg-creme p-4 text-sm">
                    <div><dt class="font-semibold">{{ __('Nom') }}</dt><dd>{{ $user->name }}</dd></div>
                    @if ($user->email)
                        <div><dt class="font-semibold">{{ __('Adresse e-mail') }}</dt><dd class="break-all">{{ $user->email }}</dd></div>
                    @endif
                    <div><dt class="font-semibold">{{ __('Connexion') }}</dt><dd>{{ $google ? 'Google' : __('E-mail et mot de passe (équipe)') }}</dd></div>
                </dl>

                @if ($google)
                    <a href="{{ route('favorites') }}" class="bouton-principal mt-4 w-full">{{ __('Mes favoris') }}</a>
                @endif

                <form method="post" action="{{ route('logout') }}" class="mt-3">
                    @csrf
                    <button class="bouton-secondaire w-full">{{ __('Se déconnecter') }}</button>
                </form>
            </div>

            @if ($google)
                <section aria-labelledby="titre-commandes" class="lg:col-span-2">
                    <h2 id="titre-commandes" class="text-lg font-bold text-vert">{{ __('Mes commandes') }}</h2>

                    @forelse ($orders as $order)
                        <article class="mt-3 rounded-xl border border-neutral-200 p-4 text-sm">
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <h3 class="font-bold">{{ $order['number'] }}</h3>
                                <span class="rounded-full bg-creme px-3 py-1 text-xs font-semibold text-vert">{{ $order['status'] }}</span>
                            </div>
                            <p class="text-xs text-neutral-600">
                                {{ __('Passée le') }} {{ \Illuminate\Support\Carbon::parse($order['date'], 'UTC')->timezone('Africa/Douala')->format(__('d/m/Y à H:i')) }}
                            </p>
                            <ul class="mt-2 space-y-1">
                                @foreach ($order['items'] as $item)
                                    <li>{{ $item['quantity'] }} × {{ $item['name'] }} <span class="text-neutral-600">({{ $item['label'] }})</span></li>
                                @endforeach
                            </ul>
                            <p class="mt-2">
                                {{ __('Total :') }} <strong>{{ Money::fcfa($order['total']) }}</strong> ·
                                @if ($order['balance'] > 0)
                                    {{ __('Reste à payer :') }} <strong>{{ Money::fcfa($order['balance']) }}</strong>
                                @elseif ($order['balance'] < 0)
                                    {{ __('À vous rembourser :') }} <strong>{{ Money::fcfa(-$order['balance']) }}</strong>
                                @else
                                    {{ __('Rien à payer') }}
                                @endif
                            </p>
                            <p class="mt-1 flex flex-wrap gap-4"><a href="{{ route('account.order', $order['number']) }}" class="font-semibold text-vert underline">{{ __('Détail, suivi et reçus') }}</a> <a href="{{ route('order.confirmation', $order['number']) }}" class="text-vert underline">{{ __('Voir le récapitulatif') }}</a></p>
                        </article>
                    @empty
                        <p class="mt-3 rounded-xl border border-dashed border-neutral-300 p-4 text-sm text-neutral-600">
                            {{ __('Aucune commande pour l’instant.') }}
                        </p>
                    @endforelse

                    <div class="mt-4">{{ $orders->links() }}</div>

                    @if ($returns->isNotEmpty())
                        <h2 class="mt-6 text-lg font-bold text-vert">{{ __('Mes retours') }}</h2>
                        <ul class="mt-2 space-y-1 text-sm">
                            @foreach ($returns as $r)
                                <li>{{ $r->number }} · {{ $r->order_number }} · {{ __(\App\Domain\Returns\ProcessReturn::STATUSES[$r->status]) }}@if ($r->status === 'received') · {{ Money::fcfa((int) $r->merchandise_amount + (int) $r->delivery_refund) }}@endif</li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif
        </div>

        @if ($google)
            <x-mon-compte :user="$user" :profile="$profile"/>
        @endif

        @if ($google)
            <section aria-labelledby="titre-suggestions" class="mt-12">
                <h2 id="titre-suggestions" class="text-lg font-bold text-vert">{{ __('Proposés d’après vos favoris') }}</h2>
                @if ($suggestions)
                    <ul class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                        @foreach ($suggestions as $produit)
                            <li><x-carte-produit :produit="$produit"/></li>
                        @endforeach
                    </ul>
                @elseif ($hasFavorites)
                    <p class="mt-3 text-sm text-neutral-600">{{ __('Pas encore d’autre article proche de vos favoris.') }}</p>
                @else
                    <p class="mt-3 text-sm text-neutral-600">{{ __('Ajoutez un article à vos favoris avec le cœur : nous vous proposerons des articles proches.') }}</p>
                @endif
            </section>
        @endif
    </div>
</x-mise-en-page>
