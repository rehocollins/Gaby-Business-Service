@props(['produit'])

@php
    use App\Support\Money;

    $prix = array_column($produit['variants'], 'price');
    $gros = collect($produit['variants'])->filter(fn ($v) => $v['wholesale'] !== null);
    $rupture = array_sum(array_column($produit['variants'], 'stock')) === 0;
@endphp

<a href="{{ route('product', $produit['slug']) }}" {{ $attributes->merge(['class' => 'group block']) }}>
    <div class="relative overflow-hidden rounded-xl">
        <x-visuel :tint="$produit['tint']" :image="$produit['images'][0]['thumb'] ?? null" :alt="$produit['name']" :decoratif="true" class="transition group-hover:scale-105 motion-reduce:transform-none"/>
        @if ($rupture)
            <span class="absolute left-2 top-2 rounded-full bg-epice px-3 py-1 text-xs font-semibold text-white">{{ __('Rupture de stock') }}</span>
        @endif
    </div>
    <p class="mt-2 line-clamp-2 text-sm leading-snug group-hover:underline">{{ $produit['name'] }}</p>
    <p class="mt-1 font-bold">
        @if (min($prix) === max($prix))
            {{ Money::fcfa($prix[0]) }}
        @else
            {{ number_format(min($prix), 0, ',', ' ') }} – {{ Money::fcfa(max($prix)) }}
        @endif
    </p>
    @if ($gros->isNotEmpty())
        <p class="text-xs text-vert">
            @if ($gros->unique(fn ($v) => $v['wholesale'].'-'.$v['min'])->count() === 1)
                {{ __('Gros : dès :n à :prix', ['n' => $gros->first()['min'], 'prix' => Money::fcfa($gros->first()['wholesale'])]) }}
            @else
                {{ __('Gros : à partir de :prix', ['prix' => Money::fcfa($gros->min('wholesale'))]) }}
            @endif
        </p>
    @endif
</a>
