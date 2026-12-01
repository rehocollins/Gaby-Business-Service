@php use App\Domain\Reviews\Reviews; @endphp

<x-equipe :titre="__('Avis des clients')">
    <p class="mt-2 max-w-2xl text-sm text-neutral-600">{{ __('Un avis n’est visible qu’après votre accord. Vous ne pouvez pas modifier son texte. Un avis négatif n’est pas refusé pour ce seul motif.') }}</p>
    <nav aria-label="{{ __('Filtrer les avis') }}" class="mt-4 flex flex-wrap gap-2 text-sm">
        @foreach (Reviews::STATUSES as $cle => $libelle)
            <a href="{{ route('staff.reviews', ['etat' => $cle]) }}" @if ($cle === $status) aria-current="page" @endif class="rounded-full border px-3 py-1.5 {{ $cle === $status ? 'border-vert bg-vert text-white' : 'border-neutral-300 bg-white' }}">{{ __($libelle) }}</a>
        @endforeach
    </nav>

    <ul class="mt-4 max-w-2xl space-y-3">
        @forelse ($reviews as $r)
            <li class="bloc bg-white text-sm">
                <p><strong class="text-vert">{{ $r->name }}</strong> · {{ $r->author }} · <span aria-label="{{ __('Note :n sur 5', ['n' => $r->rating]) }}">{{ str_repeat('★', $r->rating).str_repeat('☆', 5 - $r->rating) }}</span></p>
                @if ($r->comment)<p class="mt-1 whitespace-pre-line break-words">{{ $r->comment }}</p>@endif
                @if ($r->moderation_reason)<p class="mt-1 text-xs text-neutral-600">{{ __('Motif :') }} {{ $r->moderation_reason }}</p>@endif
                <form method="post" action="{{ route('staff.review.moderate', $r->id) }}" class="mt-3 space-y-2 border-t border-neutral-200 pt-2">
                    @csrf
                    <input type="hidden" name="vu" value="{{ $r->updated_at }}">
                    <label class="block">{{ __('Motif (pour refuser ou masquer)') }}<input name="motif" maxlength="500" class="saisie"></label>
                    <div class="flex flex-wrap gap-2">
                        @if ($r->status !== 'published')<button name="decision" value="published" class="bouton-principal">{{ __('Publier') }}</button>@endif
                        @if ($r->status === 'pending')<button name="decision" value="rejected" class="bouton-secondaire">{{ __('Refuser') }}</button>@endif
                        @if ($r->status === 'published')<button name="decision" value="hidden" class="bouton-secondaire">{{ __('Masquer') }}</button>@endif
                    </div>
                </form>
            </li>
        @empty
            <li class="rounded-xl border border-dashed border-neutral-300 bg-white p-4 text-sm text-neutral-600">{{ __('Aucun avis dans cette liste.') }}</li>
        @endforelse
    </ul>
</x-equipe>
