@props(['payments'])

@php use App\Support\Money; @endphp

@if (count($payments) > 0)
    <ul class="mt-2 space-y-1 text-sm">
        @foreach ($payments as $p)
            <li>
                {{ \Illuminate\Support\Carbon::parse($p->created_at, 'UTC')->timezone('Africa/Douala')->format('d/m/Y') }} ·
                {{ $p->method === 'transfer' ? __('Report') : ($p->amount < 0 ? __('Remboursement') : __('Paiement')) }}
                <strong>{{ Money::fcfa(abs((int) $p->amount)) }}</strong> ·
                <a href="{{ route('receipt', $p->id) }}" class="text-vert underline">{{ __('Voir le reçu') }}</a>
            </li>
        @endforeach
    </ul>
@endif
