@props(['nom', 'libelle', 'type' => 'text', 'facultatif' => false, 'aide' => null, 'max' => 191, 'valeur' => null, 'fige' => false])

@php $id = 'champ-'.str_replace('.', '-', $nom); @endphp

<div {{ $attributes }}>
    <label for="{{ $id }}" class="block text-sm font-semibold">
        {{ $libelle }} @if ($facultatif)<span class="font-normal text-neutral-500">(facultatif)</span>@endif
    </label>
    <input id="{{ $id }}" name="{{ $nom }}" type="{{ $type }}" maxlength="{{ $max }}" value="{{ $valeur }}" @readonly($fige)
           autocomplete="off" aria-describedby="{{ $id }}-erreur"
           class="mt-1 w-full rounded-xl border border-neutral-300 p-3 text-sm read-only:bg-neutral-100 aria-invalid:border-epice">
    @if ($aide)<p class="mt-1 text-xs text-neutral-600">{{ $aide }}</p>@endif
    <p id="{{ $id }}-erreur" data-erreur-de="{{ $nom }}" class="mt-1 text-xs font-semibold text-epice" hidden></p>
</div>
