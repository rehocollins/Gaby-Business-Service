@props(['point' => null])

@php
    $cle = $point ? "retrait-$point->id" : 'retrait-nouveau';
    $v = fn (string $champ, mixed $defaut = '') => old('formulaire') === $cle ? old($champ) : ($point?->$champ ?? $defaut);
    $active = old('formulaire') === $cle ? (bool) old('active') : (bool) ($point?->active ?? true);
@endphp

<form method="post" action="{{ $point ? route('staff.delivery.pickup.update', $point->id) : route('staff.delivery.pickup.store') }}" class="mt-3 space-y-3" novalidate>
    @csrf
    @if ($point) @method('PUT') @endif
    <input type="hidden" name="formulaire" value="{{ $cle }}">
    <label class="block text-sm font-semibold">{{ __('Nom du point') }}
        <input name="name" maxlength="120" value="{{ $v('name') }}" class="saisie">
    </label>
    <label class="block text-sm font-semibold">{{ __('Adresse et repère') }}
        <input name="address" maxlength="255" value="{{ $v('address') }}" class="saisie">
    </label>
    <label class="block text-sm font-semibold">{{ __('Délai de préparation (facultatif)') }}
        <input name="preparation_delay" maxlength="120" value="{{ $v('preparation_delay') }}" class="saisie">
    </label>
    <label class="block text-sm font-semibold">{{ __('Ordre d’affichage (le plus petit d’abord)') }}
        <input name="position" inputmode="numeric" value="{{ $v('position', 0) }}" class="saisie">
    </label>
    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="active" value="1" @checked($active) class="mt-1 size-4 accent-vert"> {{ __('Proposé aux clients') }}</label>
    <button class="bouton-principal w-full">{{ $point ? __('Enregistrer le point') : __('Ajouter le point') }}</button>
</form>
