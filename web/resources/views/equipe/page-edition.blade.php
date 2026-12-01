<x-equipe :titre="__($titre)">
    <p class="mt-1 text-sm"><a href="{{ route('staff.pages') }}" class="underline">← {{ __('Toutes les pages') }}</a></p>
    <p class="mt-3 text-sm">{{ __('État :') }} <strong>{{ $published ? __('publiée') : __('pas visible des clients') }}</strong>@if ($unpublished) · <strong class="text-epice">{{ __('le brouillon contient des changements non publiés') }}</strong>@endif</p>
    @if ($published)
        <p class="mt-1 text-sm"><a href="{{ route('page', $slug) }}" class="underline">{{ __('Voir la page publiée') }}</a></p>
    @endif
    @if ($hasTemplate)
        <p class="mt-2 max-w-2xl text-sm"><a href="{{ route('staff.page', [$slug, 'modele' => 1]) }}" class="text-vert underline">{{ __('Partir du modèle') }}</a> {{ __('(il remplace le texte affiché ci-dessous, sans rien enregistrer). Ce modèle n’est pas un avis juridique : faites relire votre texte.') }}</p>
    @endif

    <form method="post" action="{{ route('staff.page.save', $slug) }}" class="bloc mt-4 max-w-2xl space-y-3 bg-white">
        @csrf
        @method('PUT')
        <div>
            <label for="body" class="block text-sm font-semibold">{{ __('Texte de la page') }}</label>
            <p id="aide-body" class="mt-1 text-xs text-neutral-600">{{ __('Titre :') }} <code>## {{ __('Mon titre') }}</code>. {{ __('Liste : une ligne commençant par') }} <code>- </code>. {{ __('Gras :') }} <code>**{{ __('mot') }}**</code>. {{ __('Laissez une ligne vide entre deux paragraphes.') }}</p>
            <textarea id="body" name="body" rows="18" maxlength="50000" aria-describedby="aide-body" class="saisie mt-2">{{ old('body', $body) }}</textarea>
        </div>
        <button name="action" value="brouillon" class="bouton-secondaire w-full">{{ __('Enregistrer le brouillon') }}</button>
        <label class="flex items-start gap-2 border-t border-neutral-200 pt-3 text-sm"><input type="checkbox" name="confirm" value="1" class="mt-1 size-4 accent-vert"> {{ __('J’ai relu ce texte : les clients peuvent le voir.') }}</label>
        <button name="action" value="publier" class="bouton-principal w-full">{{ __('Publier la page') }}</button>
    </form>

    <p class="mt-3 text-sm"><a href="{{ route('staff.page.preview', $slug) }}" class="underline">{{ __('Aperçu du brouillon enregistré') }}</a></p>
    @if ($published)
        <form method="post" action="{{ route('staff.page.unpublish', $slug) }}" class="mt-4">
            @csrf
            @method('DELETE')
            <button class="text-sm text-epice underline">{{ __('Retirer la page de la boutique') }}</button>
        </form>
    @endif
</x-equipe>
