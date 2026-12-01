@php
    use App\Domain\Discounts\Discounts;
    use App\Support\Money;
@endphp

<x-equipe :titre="__('Codes de réduction')">
    <p class="mt-2 max-w-2xl text-sm text-neutral-600">{{ __('La réduction porte sur les articles, jamais sur la livraison, et s’ajoute au prix de gros. Un code par commande.') }}</p>

    <ul class="mt-4 max-w-2xl space-y-3">
        @forelse ($codes as $c)
            <li class="bloc flex flex-wrap items-center justify-between gap-3 bg-white text-sm">
                <span>
                    <strong class="text-vert">{{ $c->code }}</strong> · {{ $c->type === 'percent' ? "$c->value %" : Money::fcfa((int) $c->value) }}
                    <span class="block text-xs text-neutral-600">
                        {{ __('Utilisé :n fois', ['n' => $c->used_count]) }}@if ($c->max_uses) / {{ $c->max_uses }}@endif
                        @if ($c->min_subtotal) · {{ __('dès :montant', ['montant' => Money::fcfa((int) $c->min_subtotal)]) }}@endif
                        @if ($c->max_uses_per_customer) · {{ __(':n par client', ['n' => $c->max_uses_per_customer]) }}@endif
                        @if ($c->starts_on) · {{ __('Du') }} {{ date('d/m/Y', strtotime($c->starts_on)) }}@endif
                        @if ($c->ends_on) · {{ __('Au') }} {{ date('d/m/Y', strtotime($c->ends_on)) }}@endif
                        @unless ($c->active) · <strong class="text-epice">{{ __('désactivé') }}</strong>@endunless
                    </span>
                </span>
                <form method="post" action="{{ route('staff.discount.toggle', $c->id) }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="active" value="{{ $c->active ? '0' : '1' }}">
                    <button class="font-semibold underline {{ $c->active ? 'text-epice' : 'text-vert' }}">{{ $c->active ? __('Désactiver') : __('Réactiver') }}</button>
                </form>
            </li>
        @empty
            <li class="rounded-xl border border-dashed border-neutral-300 bg-white p-4 text-sm text-neutral-600">{{ __('Aucun code.') }}</li>
        @endforelse
    </ul>

    <form method="post" action="{{ route('staff.discounts.store') }}" class="bloc mt-5 grid max-w-2xl gap-3 bg-white text-sm sm:grid-cols-2" novalidate>
        @csrf
        <h2 class="font-bold sm:col-span-2">{{ __('Nouveau code') }}</h2>
        <label class="font-semibold">{{ __('Code') }}<input name="code" maxlength="40" value="{{ old('code') }}" autocapitalize="characters" class="saisie font-normal"></label>
        <label class="font-semibold">{{ __('Type') }}
            <select name="type" class="saisie font-normal">@foreach (Discounts::TYPES as $cle => $libelle)<option value="{{ $cle }}" @selected(old('type') === $cle)>{{ __($libelle) }}</option>@endforeach</select>
        </label>
        <label class="font-semibold">{{ __('Valeur') }}<input name="value" inputmode="numeric" value="{{ old('value') }}" class="saisie font-normal"></label>
        <label class="font-semibold">{{ __('Articles au minimum (FCFA, facultatif)') }}<input name="min_subtotal" inputmode="numeric" value="{{ old('min_subtotal') }}" class="saisie font-normal"></label>
        <label class="font-semibold">{{ __('Nombre total d’utilisations (facultatif)') }}<input name="max_uses" inputmode="numeric" value="{{ old('max_uses') }}" class="saisie font-normal"></label>
        <label class="font-semibold">{{ __('Par client (facultatif)') }}<input name="max_uses_per_customer" inputmode="numeric" value="{{ old('max_uses_per_customer') }}" class="saisie font-normal"></label>
        <label class="font-semibold">{{ __('Premier jour (facultatif)') }}<input type="date" name="starts_on" value="{{ old('starts_on') }}" class="saisie font-normal"></label>
        <label class="font-semibold">{{ __('Dernier jour (facultatif)') }}<input type="date" name="ends_on" value="{{ old('ends_on') }}" class="saisie font-normal"></label>
        <p class="text-xs text-neutral-600 sm:col-span-2">{{ __('« Par client » compte par compte Google, ou par numéro WhatsApp sans compte : un autre numéro permet de réutiliser le code.') }}</p>
        <button class="bouton-principal sm:col-span-2">{{ __('Créer le code') }}</button>
    </form>
</x-equipe>
