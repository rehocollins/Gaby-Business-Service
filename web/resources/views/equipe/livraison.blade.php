@php
    use App\Support\Money;
    [$destinations, $zones] = $zones->partition(fn ($z) => $z->kind === 'shipping');
@endphp

<x-equipe :titre="__('Livraison')">
    @if ($zones->where('active', true)->isEmpty())
        <p class="mt-3 max-w-xl rounded-xl border border-epice bg-white p-3 text-sm font-semibold text-epice">{{ __('Aucune zone n’est active : les clients ne peuvent pas choisir la livraison.') }}</p>
    @endif
    @if ($zones->where('active', true)->contains(fn ($z) => str_contains($z->name, '(exemple)')))
        <p class="mt-3 max-w-xl rounded-xl bg-creme p-3 text-sm">{{ __('Des zones d’exemple sont encore visibles. Remplacez leur nom, leurs quartiers et leurs tarifs par les vôtres, ou masquez-les.') }}</p>
    @endif

    <section class="mt-5 max-w-xl" aria-labelledby="titre-zones">
        <h2 id="titre-zones" class="text-lg font-bold">{{ __('Zones de livraison à Yaoundé') }}</h2>
        <p class="mt-1 text-sm text-neutral-600">{{ __('Un changement de tarif ne modifie pas les commandes déjà passées. Une zone n’est jamais supprimée : décochez « Proposée aux clients » pour la masquer.') }}</p>
        <ul class="mt-3 space-y-3">
            @foreach ($zones as $zone)
                <li class="bloc bg-white">
                    <details @if (old('formulaire') === "zone-$zone->id") open @endif>
                        <summary class="cursor-pointer">
                            <strong class="text-vert">{{ $zone->name }}</strong>
                            <span class="mt-1 block text-sm">{{ Money::fcfa((int) $zone->fee) }}@if ($zone->free_above !== null) · {{ __('gratuite dès :prix', ['prix' => Money::fcfa((int) $zone->free_above)]) }}@endif @unless ($zone->active)· <strong class="text-epice">{{ __('masquée') }}</strong>@endunless</span>
                        </summary>
                        <x-formulaire-zone :zone="$zone"/>
                    </details>
                </li>
            @endforeach
        </ul>
        <div class="bloc mt-3 bg-white">
            <details @if (old('formulaire') === 'zone-nouvelle' || $zones->isEmpty()) open @endif>
                <summary class="cursor-pointer font-semibold text-vert">{{ __('+ Ajouter une zone') }}</summary>
                <x-formulaire-zone/>
            </details>
        </div>
    </section>

    <section class="mt-8 max-w-xl" aria-labelledby="titre-expedition">
        <h2 id="titre-expedition" class="text-lg font-bold">{{ __('Expédition hors de Yaoundé') }}</h2>
        <p class="mt-1 text-sm text-neutral-600">{{ __('Le client paie d’avance, après votre confirmation. La commande ne peut être marquée « expédiée » qu’une fois payée. Sans destination proposée, l’expédition n’apparaît pas.') }}</p>
        <ul class="mt-3 space-y-3">
            @foreach ($destinations as $destination)
                <li class="bloc bg-white">
                    <details @if (old('formulaire') === "zone-$destination->id") open @endif>
                        <summary class="cursor-pointer">
                            <strong class="text-vert">{{ $destination->name }}</strong>
                            <span class="mt-1 block text-sm">{{ Money::fcfa((int) $destination->fee) }}@if ($destination->any_city) · {{ __('le client écrit sa ville') }} @endif @unless ($destination->active)· <strong class="text-epice">{{ __('masquée') }}</strong>@endunless</span>
                        </summary>
                        <x-formulaire-zone :zone="$destination"/>
                    </details>
                </li>
            @endforeach
        </ul>
        <div class="bloc mt-3 bg-white">
            <details @if (old('formulaire') === 'destination-nouvelle') open @endif>
                <summary class="cursor-pointer font-semibold text-vert">{{ __('+ Ajouter une destination') }}</summary>
                <x-formulaire-zone genre="shipping"/>
            </details>
        </div>
    </section>

    <section class="mt-8 max-w-xl" aria-labelledby="titre-retraits">
        <h2 id="titre-retraits" class="text-lg font-bold">{{ __('Points de retrait') }}</h2>
        <p class="mt-1 text-sm text-neutral-600">{{ __('Sans point proposé, le choix « Retrait en boutique » disparaît pour les clients.') }}</p>
        <ul class="mt-3 space-y-3">
            @foreach ($pickups as $point)
                <li class="bloc bg-white">
                    <details @if (old('formulaire') === "retrait-$point->id") open @endif>
                        <summary class="cursor-pointer">
                            <strong class="text-vert">{{ $point->name }}</strong>
                            <span class="mt-1 block text-sm">{{ $point->address }} @unless ($point->active)· <strong class="text-epice">{{ __('masqué') }}</strong>@endunless</span>
                        </summary>
                        <x-formulaire-retrait :point="$point"/>
                    </details>
                </li>
            @endforeach
        </ul>
        <div class="bloc mt-3 bg-white">
            <details @if (old('formulaire') === 'retrait-nouveau') open @endif>
                <summary class="cursor-pointer font-semibold text-vert">{{ __('+ Ajouter un point de retrait') }}</summary>
                <x-formulaire-retrait/>
            </details>
        </div>
    </section>
</x-equipe>
