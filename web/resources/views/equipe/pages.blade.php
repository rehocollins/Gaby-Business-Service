<x-equipe :titre="__('Pages de la boutique')">
    <p class="mt-2 max-w-xl text-sm text-neutral-600">{{ __('Les clients ne voient qu’une page publiée. Chaque publication des conditions de vente est gardée : une commande conserve la version acceptée.') }}</p>
    <ul class="mt-4 max-w-xl space-y-3">
        @foreach ($titles as $slug => $titre)
            <li>
                <a href="{{ route('staff.page', $slug) }}" class="bloc flex items-center justify-between gap-3 bg-white hover:border-vert">
                    <strong class="text-vert">{{ __($titre) }}</strong>
                    <span class="shrink-0 text-xs font-semibold">
                        @if ($states->get($slug)?->published_version_id) {{ __('Publiée') }} @elseif ($states->has($slug)) {{ __('Brouillon') }} @else {{ __('À rédiger') }} @endif
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</x-equipe>
