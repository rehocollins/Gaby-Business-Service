@php use App\Support\Money; @endphp

<x-mise-en-page titre="Mon compte">
    <div class="conteneur py-10">
        <h1 class="text-2xl font-bold text-vert">Mon compte</h1>

        <div class="mt-4 grid items-start gap-8 lg:grid-cols-3">
            <div>
                <dl class="space-y-2 rounded-xl bg-creme p-4 text-sm">
                    <div><dt class="font-semibold">Nom</dt><dd>{{ $user->name }}</dd></div>
                    @if ($user->email)
                        <div><dt class="font-semibold">Adresse e-mail</dt><dd class="break-all">{{ $user->email }}</dd></div>
                    @endif
                    <div><dt class="font-semibold">Connexion</dt><dd>{{ $google ? 'Google' : 'E-mail et mot de passe (équipe)' }}</dd></div>
                </dl>

                @if ($google)
                    <a href="{{ route('favorites') }}" class="bouton-principal mt-4 w-full">Mes favoris</a>
                @endif

                <form method="post" action="{{ route('logout') }}" class="mt-3">
                    @csrf
                    <button class="bouton-secondaire w-full">Se déconnecter</button>
                </form>
            </div>

            @if ($google)
                <section aria-labelledby="titre-commandes" class="lg:col-span-2">
                    <h2 id="titre-commandes" class="text-lg font-bold text-vert">Mes commandes</h2>

                    @forelse ($orders as $order)
                        <article class="mt-3 rounded-xl border border-neutral-200 p-4 text-sm">
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <h3 class="font-bold">{{ $order['number'] }}</h3>
                                <span class="rounded-full bg-creme px-3 py-1 text-xs font-semibold text-vert">{{ $order['status'] }}</span>
                            </div>
                            <p class="text-xs text-neutral-600">
                                Passée le {{ \Illuminate\Support\Carbon::parse($order['date'], 'UTC')->timezone('Africa/Douala')->format('d/m/Y à H:i') }}
                            </p>
                            <ul class="mt-2 space-y-1">
                                @foreach ($order['items'] as $item)
                                    <li>{{ $item['quantity'] }} × {{ $item['name'] }} <span class="text-neutral-600">({{ $item['label'] }})</span></li>
                                @endforeach
                            </ul>
                            <p class="mt-2">
                                Total : <strong>{{ Money::fcfa($order['total']) }}</strong> ·
                                @if ($order['balance'] > 0)
                                    Reste à payer : <strong>{{ Money::fcfa($order['balance']) }}</strong>
                                @elseif ($order['balance'] < 0)
                                    À vous rembourser : <strong>{{ Money::fcfa(-$order['balance']) }}</strong>
                                @else
                                    Rien à payer
                                @endif
                            </p>
                            <p class="mt-1"><a href="{{ route('order.confirmation', $order['number']) }}" class="text-vert underline">Voir le récapitulatif</a></p>
                        </article>
                    @empty
                        <p class="mt-3 rounded-xl border border-dashed border-neutral-300 p-4 text-sm text-neutral-600">
                            Aucune commande pour l’instant.
                        </p>
                    @endforelse

                    <div class="mt-4">{{ $orders->links() }}</div>
                </section>
            @endif
        </div>

        @if ($google)
            <section aria-labelledby="titre-suggestions" class="mt-12">
                <h2 id="titre-suggestions" class="text-lg font-bold text-vert">Proposés d’après vos favoris</h2>
                @if ($suggestions)
                    <ul class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                        @foreach ($suggestions as $produit)
                            <li><x-carte-produit :produit="$produit"/></li>
                        @endforeach
                    </ul>
                @elseif ($hasFavorites)
                    <p class="mt-3 text-sm text-neutral-600">Pas encore d’autre article proche de vos favoris.</p>
                @else
                    <p class="mt-3 text-sm text-neutral-600">Ajoutez un article à vos favoris avec le cœur : nous vous proposerons des articles proches.</p>
                @endif
            </section>
        @endif
    </div>
</x-mise-en-page>
