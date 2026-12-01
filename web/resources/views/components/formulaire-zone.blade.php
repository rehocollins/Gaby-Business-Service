@props(['zone' => null, 'genre' => 'local'])

@php
    $expedition = ($zone->kind ?? $genre) === 'shipping';
    $cle = $zone ? "zone-$zone->id" : ($expedition ? 'destination-nouvelle' : 'zone-nouvelle');
    // Après un refus, la saisie ne revient que dans le formulaire envoyé.
    $v = fn (string $champ, mixed $defaut = '') => old('formulaire') === $cle ? old($champ) : ($zone?->$champ ?? $defaut);
    $active = old('formulaire') === $cle ? (bool) old('active') : (bool) ($zone?->active ?? true);
@endphp

<form method="post" action="{{ $zone ? route('staff.delivery.zone.update', $zone->id) : route('staff.delivery.zone.store') }}" class="mt-3 space-y-3" novalidate>
    @csrf
    @if ($zone) @method('PUT') @endif
    <input type="hidden" name="formulaire" value="{{ $cle }}">
    @unless ($zone)<input type="hidden" name="kind" value="{{ $expedition ? 'shipping' : 'local' }}">@endunless
    <label class="block text-sm font-semibold">{{ $expedition ? 'Nom de la destination (une ville, ou « Toute ville hors de Yaoundé »)' : 'Nom de la zone' }}
        <input name="name" maxlength="{{ $expedition ? 60 : 120 }}" value="{{ $v('name') }}" class="saisie">
    </label>
    @if ($expedition)
        @php $libre = old('formulaire') === $cle ? (bool) old('any_city') : (bool) ($zone->any_city ?? false); @endphp
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="any_city" value="1" @checked($libre) class="mt-1 size-4 accent-vert"> Le client écrit le nom de sa ville (pour une destination qui couvre plusieurs villes)</label>
    @endif
    <label class="block text-sm font-semibold">{{ $expedition ? 'Précisions pour le client (facultatif : agence, conditions…)' : 'Quartiers couverts' }}
        <textarea name="neighborhoods" rows="3" maxlength="2000" class="saisie">{{ $v('neighborhoods') }}</textarea>
    </label>
    <label class="block text-sm font-semibold">{{ $expedition ? 'Frais d’expédition (FCFA)' : 'Frais de livraison (FCFA)' }}
        <input name="fee" inputmode="numeric" value="{{ $v('fee') }}" class="saisie">
    </label>
    <label class="block text-sm font-semibold">{{ $expedition ? 'Expédition gratuite' : 'Livraison gratuite' }} à partir de (FCFA, facultatif)
        <input name="free_above" inputmode="numeric" value="{{ $v('free_above') }}" class="saisie">
    </label>
    <label class="block text-sm font-semibold">Délai annoncé (facultatif, ex. « 24 à 48 h »)
        <input name="delay_text" maxlength="120" value="{{ $v('delay_text') }}" class="saisie">
    </label>
    <label class="block text-sm font-semibold">Ordre d’affichage (le plus petit d’abord)
        <input name="position" inputmode="numeric" value="{{ $v('position', 0) }}" class="saisie">
    </label>
    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="active" value="1" @checked($active) class="mt-1 size-4 accent-vert"> Proposée aux clients</label>
    <button class="bouton-principal w-full">{{ $expedition ? ($zone ? 'Enregistrer la destination' : 'Ajouter la destination') : ($zone ? 'Enregistrer la zone' : 'Ajouter la zone') }}</button>
</form>
