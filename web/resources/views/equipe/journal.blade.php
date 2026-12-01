@php
    use App\Domain\Staff\AuditTrail;

    $lisible = function (?string $json) {
        if ($json === null) {
            return null;
        }
        $texte = json_encode(json_decode($json, true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return mb_strlen($texte) > 400 ? mb_substr($texte, 0, 400).'…' : $texte;
    };
@endphp

<x-equipe :titre="__('Journal des actions')">
    <p class="mt-2 max-w-2xl text-sm text-neutral-600">{{ __('Les actions sensibles de l’équipe et du serveur. Ce journal ne peut être ni modifié ni effacé depuis la boutique.') }}</p>

    <form method="get" class="mt-4 flex flex-wrap items-end gap-2">
        <label class="text-sm font-semibold">{{ __('Action') }}
            <select name="action" class="saisie">
                <option value="">{{ __('Toutes') }}</option>
                @foreach (AuditTrail::LABELS as $cle => $libelle)<option value="{{ $cle }}" @selected($action === $cle)>{{ __($libelle) }}</option>@endforeach
            </select>
        </label>
        <button class="bouton-secondaire !py-2.5">{{ __('Filtrer') }}</button>
    </form>

    <ul class="mt-4 max-w-3xl space-y-2">
        @forelse ($entries as $e)
            <li class="bloc bg-white !p-3 text-sm">
                <p><strong>{{ __(AuditTrail::LABELS[$e->action] ?? $e->action) }}</strong> · {{ \Illuminate\Support\Carbon::parse($e->created_at, 'UTC')->timezone('Africa/Douala')->format(__('d/m/Y à H:i')) }} · {{ $e->author ?? __('serveur') }}</p>
                <p class="text-xs text-neutral-600">{{ $e->subject_type }}@if ($e->subject_id) n° {{ $e->subject_id }}@endif</p>
                @if ($e->before !== null || $e->after !== null)
                    <details class="mt-1">
                        <summary class="cursor-pointer text-xs text-vert underline">{{ __('Détail') }}</summary>
                        @if ($e->before !== null)<p class="mt-1 break-all text-xs">{{ __('Avant :') }} {{ $lisible($e->before) }}</p>@endif
                        @if ($e->after !== null)<p class="mt-1 break-all text-xs">{{ __('Après :') }} {{ $lisible($e->after) }}</p>@endif
                    </details>
                @endif
            </li>
        @empty
            <li class="text-sm text-neutral-600">{{ __('Aucune action enregistrée.') }}</li>
        @endforelse
    </ul>
    <div class="mt-4 max-w-3xl">{{ $entries->links() }}</div>
</x-equipe>
