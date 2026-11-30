@props(['produit'])

@php
    $mode = session(App\Http\AccountSession::PROVIDER);
    $client = auth()->check() && $mode === App\Domain\Auth\Identity::GOOGLE;
    $favori = $client && app(App\Domain\Favorites\ManageFavorites::class)->has(auth()->id(), $produit['id']);
    $style = 'grid size-10 place-items-center rounded-full bg-white text-lg shadow hover:ring-2 hover:ring-or';
@endphp

@if ($client)
    <form method="post" action="{{ route($favori ? 'favorites.destroy' : 'favorites.store', $produit['id']) }}" class="absolute right-3 top-3">
        @csrf
        @if ($favori)
            @method('DELETE')
        @endif
        <button data-coeur aria-pressed="{{ $favori ? 'true' : 'false' }}" title="{{ $favori ? 'Retirer des favoris' : 'Ajouter aux favoris' }}"
                class="{{ $style }} {{ $favori ? 'text-epice' : '' }}">
            <span aria-hidden="true">{{ $favori ? '♥' : '♡' }}</span>
            <span class="sr-only">{{ $favori ? 'Retirer des favoris' : 'Ajouter aux favoris' }}</span>
        </button>
    </form>
@elseif (! auth()->check())
    <a href="{{ route('favorites.signin', $produit['slug']) }}" rel="nofollow" data-coeur title="Se connecter pour ajouter aux favoris" class="absolute right-3 top-3 {{ $style }}">
        <span aria-hidden="true">♡</span>
        <span class="sr-only">Se connecter pour ajouter aux favoris</span>
    </a>
@endif
