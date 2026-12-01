@php use App\Domain\Orders\OrderMessage; use App\Domain\Orders\OrderStatus; @endphp

<x-equipe :titre="__('Rappel du lot :n', ['n' => $lot->lot_number])">
    <p class="mt-1 text-sm"><a href="{{ route('staff.lots', $lot->product_id) }}" class="underline">← {{ __('Retour aux lots') }}</a></p>
    <p class="mt-3 text-sm">{{ $lot->name }} · {{ $lot->label }}</p>
    <ol class="mt-2 max-w-2xl list-decimal pl-5 text-sm text-neutral-600">
        <li>{{ __('Bloquez le lot.') }}</li>
        <li>{{ __('Prévenez les clients ci-dessous et notez qui a été joint.') }}</li>
        <li>{{ __('Enregistrez les retours et isolez les produits.') }}</li>
    </ol>
    <ul class="mt-4 max-w-2xl space-y-2">
        @forelse ($orders as $o)
            <li class="bloc bg-white text-sm">
                <p><a href="{{ route('staff.order', $o->id) }}" class="font-bold text-vert underline">{{ $o->number }}</a> · {{ OrderStatus::from($o->status)->label() }} · {{ __(':n unités', ['n' => $o->quantity]) }}</p>
                <p>{{ $o->first_name }} {{ $o->last_name }}@if ($o->whatsapp_phone) · <a href="{{ OrderMessage::whatsappLink($o->whatsapp_phone, "Bonjour $o->first_name, au sujet de votre commande n° $o->number : un article de notre boutique est rappelé. Merci de ne pas l’utiliser et de nous répondre. — Gaby Business & Services") }}" target="_blank" rel="noopener noreferrer" class="underline">{{ $o->whatsapp_phone }}</a>@endif</p>
            </li>
        @empty
            <li class="text-sm text-neutral-600">{{ __('Aucune commande n’a reçu ce lot.') }}</li>
        @endforelse
    </ul>
</x-equipe>
