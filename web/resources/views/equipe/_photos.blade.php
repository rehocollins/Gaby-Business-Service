@php
    $maximum = (int) config('shop.photos.max_per_product');
    $restantes = $maximum - count($photos);
@endphp

<section class="bloc mt-5 bg-white" aria-labelledby="titre-photos">
    <h2 id="titre-photos" class="font-bold">{{ __('Photos') }} <span class="font-normal text-neutral-500">({{ __(':n sur :max', ['n' => count($photos), 'max' => $maximum]) }})</span></h2>

    @if ($photos)
        <ul class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach ($photos as $photo)
                <li class="rounded-xl border border-neutral-200 p-2">
                    <img src="{{ \App\Domain\Catalog\ProductPhotos::urls($photo->path)['thumb'] }}" alt="{{ __('Photo :n de :nom', ['n' => $loop->iteration, 'nom' => $product->name]) }}" loading="lazy" class="block aspect-square w-full rounded-lg bg-neutral-100 object-contain">
                    @if ($loop->first)
                        <p class="mt-2 text-center text-xs font-bold text-vert">{{ __('Photo principale') }}</p>
                    @else
                        <form method="post" action="{{ route('staff.product.photo.main', [$product->id, $photo->id]) }}" class="mt-2">
                            @csrf
                            @method('PUT')
                            <button class="w-full text-xs font-semibold text-vert underline">{{ __('Mettre en premier') }}<span class="sr-only"> {{ __('la photo :n', ['n' => $loop->iteration]) }}</span></button>
                        </form>
                    @endif
                    <form method="post" action="{{ route('staff.product.photo.destroy', [$product->id, $photo->id]) }}" class="mt-1">
                        @csrf
                        @method('DELETE')
                        <button class="w-full text-xs text-epice underline">{{ __('Retirer') }}<span class="sr-only"> {{ __('la photo :n', ['n' => $loop->iteration]) }}</span></button>
                    </form>
                </li>
            @endforeach
        </ul>
    @else
        <p class="mt-2 text-sm text-neutral-600">{{ __('Aucune photo : la boutique affiche une image neutre.') }}</p>
    @endif

    @if ($restantes > 0)
        <form method="post" action="{{ route('staff.product.photos', $product->id) }}" enctype="multipart/form-data" class="mt-4">
            @csrf
            <label class="block text-sm font-semibold">{{ __('Ajouter des photos (encore :n au maximum)', ['n' => $restantes]) }}
                <input type="file" name="photos[]" multiple required accept="image/jpeg,image/png,image/webp" class="saisie">
            </label>
            <button class="bouton-principal mt-3">{{ __('Envoyer les photos') }}</button>
        </form>
        <p class="mt-2 text-xs text-neutral-600">{{ __('JPEG, PNG ou WebP, :mo Mo au plus chacune. Chaque photo est réduite et réécrite : le lieu de la prise de vue n’est pas conservé. N’envoyez que des photos dont vous détenez les droits. Une photo reste visible par qui connaît son adresse, même si le produit n’est pas publié.', ['mo' => (int) (config('shop.photos.max_bytes') / 1048576)]) }}</p>
    @endif
</section>
