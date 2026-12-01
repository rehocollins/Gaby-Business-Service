{{-- Choix de la langue. Chaque nom est écrit dans sa propre langue. --}}
<nav aria-label="Langue / Language" {{ $attributes->merge(['class' => 'flex shrink-0 gap-1 text-xs font-bold']) }}>
    @foreach (\App\Http\Middleware\SetLocale::LOCALES as $code => $nom)
        <a href="{{ route('locale', $code) }}" hreflang="{{ $code }}" lang="{{ $code }}" title="{{ $nom }}" rel="nofollow"
           @if (app()->getLocale() === $code) aria-current="true" @endif
           class="rounded-full border px-2 py-1 {{ app()->getLocale() === $code ? 'border-vert bg-vert text-white' : 'border-neutral-300 bg-white text-vert' }}">{{ strtoupper($code) }}</a>
    @endforeach
</nav>
