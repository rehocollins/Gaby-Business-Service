@props(['nom', 'libelle', 'type' => 'text', 'facultatif' => false, 'aide' => null, 'max' => 191, 'valeur' => null, 'fige' => false, 'auto' => 'off'])

@php
    $id = 'champ-'.str_replace('.', '-', $nom);
    $decrit = ($aide ? $id.'-aide ' : '').$id.'-erreur';
@endphp

<div {{ $attributes }}>
    <label for="{{ $id }}" class="block text-sm font-semibold">
        {{ $libelle }} @if ($facultatif)<span class="font-normal text-neutral-600">{{ __('(facultatif)') }}</span>@endif
    </label>
    {{-- $auto : valeur d'autocomplétion du navigateur (given-name, tel…). Un numéro ouvre le clavier numérique. --}}
    <input id="{{ $id }}" name="{{ $nom }}" type="{{ $type }}" maxlength="{{ $max }}" value="{{ $valeur }}" @readonly($fige)
           autocomplete="{{ $auto }}" @if ($type === 'tel') inputmode="tel" @endif aria-describedby="{{ $decrit }}"
           class="mt-1 w-full rounded-xl border border-neutral-300 p-3 text-sm read-only:bg-neutral-100 aria-invalid:border-epice">
    @if ($aide)<p id="{{ $id }}-aide" class="mt-1 text-xs text-neutral-600">{{ $aide }}</p>@endif
    <p id="{{ $id }}-erreur" data-erreur-de="{{ $nom }}" class="mt-1 text-xs font-semibold text-epice" hidden></p>
</div>
