<x-mise-en-page :titre="$titre">
    <article class="conteneur max-w-2xl py-6">
        @if ($apercu)
            <p class="mb-4 rounded-xl border border-epice p-3 text-sm font-semibold text-epice">{{ __('Aperçu du brouillon : les clients ne le voient pas.') }}</p>
        @endif
        <h1 class="text-2xl font-bold text-vert">{{ $titre }}</h1>
        @if ($date)
            <p class="mt-1 text-xs text-neutral-600">{{ __('Version du') }} {{ \Illuminate\Support\Carbon::parse($date, 'UTC')->timezone('Africa/Douala')->format('d/m/Y') }}</p>
        @endif
        {{-- PageText échappe tout le texte avant d'ajouter ses quelques balises. --}}
        @if (app()->getLocale() !== 'fr')
            <p class="mt-3 rounded-xl bg-creme p-3 text-sm font-semibold">{{ __('Cette page est rédigée en français : seul ce texte fait foi.') }}</p>
        @endif
        <div lang="fr" class="texte-page mt-4">{!! \App\Domain\Pages\PageText::html($body) !!}</div>
        {{-- Le numéro vient des Réglages : il n'est écrit ni dans le texte de la page ni dans le code. --}}
        @if ($slug === 'contact' && ($numero = \App\Domain\Settings\ShopWhatsapp::current()))
            <a href="{{ \App\Domain\Orders\OrderMessage::whatsappLink($numero, __('Bonjour, j’ai une question.')) }}" target="_blank" rel="noopener noreferrer" class="bouton-principal mt-6">{{ __('Écrivez-nous sur WhatsApp') }}</a>
        @endif
    </article>
</x-mise-en-page>
