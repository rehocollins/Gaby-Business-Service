@php
    $maximum = (int) config('shop.photos.max_per_product');
    $restantes = $maximum - count($photos);
@endphp

<section class="bloc mt-5 bg-white" aria-labelledby="titre-photos">
    <h2 id="titre-photos" class="font-bold">Photos <span class="font-normal text-neutral-500">({{ count($photos) }} sur {{ $maximum }})</span></h2>

    @if ($photos)
        <ul class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach ($photos as $photo)
                <li class="rounded-xl border border-neutral-200 p-2">
                    <img src="{{ \App\Domain\Catalog\ProductPhotos::urls($photo->path)['thumb'] }}" alt="Photo {{ $loop->iteration }} de {{ $product->name }}" loading="lazy" class="block aspect-square w-full rounded-lg bg-neutral-100 object-contain">
                    @if ($loop->first)
                        <p class="mt-2 text-center text-xs font-bold text-vert">Photo principale</p>
                    @else
                        <form method="post" action="{{ route('staff.product.photo.main', [$product->id, $photo->id]) }}" class="mt-2">
                            @csrf
                            @method('PUT')
                            <button class="w-full text-xs font-semibold text-vert underline">Mettre en premier<span class="sr-only"> la photo {{ $loop->iteration }}</span></button>
                        </form>
                    @endif
                    <form method="post" action="{{ route('staff.product.photo.destroy', [$product->id, $photo->id]) }}" class="mt-1">
                        @csrf
                        @method('DELETE')
                        <button class="w-full text-xs text-epice underline">Retirer<span class="sr-only"> la photo {{ $loop->iteration }}</span></button>
                    </form>
                </li>
            @endforeach
        </ul>
    @else
        <p class="mt-2 text-sm text-neutral-600">Aucune photo : la boutique affiche une image neutre.</p>
    @endif

    @if ($restantes > 0)
        <form method="post" action="{{ route('staff.product.photos', $product->id) }}" enctype="multipart/form-data" class="mt-4">
            @csrf
            <label class="block text-sm font-semibold">Ajouter des photos (encore {{ $restantes }} au maximum)
                <input type="file" name="photos[]" multiple required accept="image/jpeg,image/png,image/webp" class="saisie">
            </label>
            <button class="bouton-principal mt-3">Envoyer les photos</button>
        </form>
        <p class="mt-2 text-xs text-neutral-600">JPEG, PNG ou WebP, {{ (int) (config('shop.photos.max_bytes') / 1048576) }} Mo au plus chacune. Chaque photo est réduite et réécrite : le lieu de la prise de vue n’est pas conservé. N’envoyez que des photos dont vous détenez les droits. Une photo reste visible par qui connaît son adresse, même si le produit n’est pas publié.</p>
    @endif
</section>
