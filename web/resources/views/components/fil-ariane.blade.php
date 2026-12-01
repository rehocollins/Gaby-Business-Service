@props(['chemin', 'dernier' => null])

<nav aria-label="{{ __('Fil d’Ariane') }}" class="py-3 text-xs text-neutral-600">
    <ol class="flex flex-wrap items-center gap-x-2">
        <li><a href="{{ route('home') }}" class="hover:underline">{{ __('Accueil') }}</a></li>
        @foreach ($chemin as $categorie)
            <li aria-hidden="true">›</li>
            <li><a href="{{ route('category', $categorie['slug']) }}" class="hover:underline">{{ $categorie['name'] }}</a></li>
        @endforeach
        @if ($dernier)
            <li aria-hidden="true">›</li>
            <li aria-current="page" class="text-neutral-900">{{ $dernier }}</li>
        @endif
    </ol>
</nav>
