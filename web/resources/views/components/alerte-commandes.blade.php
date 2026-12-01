@props(['latest'])

{{-- Signal d'une nouvelle commande pendant que la page est ouverte. Sans JavaScript, il suffit de recharger. --}}
<div data-alerte-commandes data-adresse="{{ route('staff.orders.news') }}" data-derniere="{{ $latest }}" class="mt-4 max-w-3xl">
    <div role="alert" data-alerte-message hidden class="rounded-xl border-2 border-or bg-creme p-3 text-sm font-bold">
        {{ __('Nouvelle commande reçue !') }} <a href="{{ route('staff.orders') }}" class="underline">{{ __('Voir les commandes') }}</a>
    </div>
    <label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" data-alerte-son class="size-4 accent-vert"> {{ __('Sonner à chaque nouvelle commande (gardez cette page ouverte)') }}</label>
    <p role="status" data-alerte-etat hidden class="mt-1 text-sm font-semibold text-epice"></p>
</div>
@vite(['resources/js/equipe-alerte.js'])
