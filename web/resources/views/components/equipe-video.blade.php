@props(['product'])

@php use App\Domain\Catalog\ProductVideo; @endphp

<section class="bloc mt-4 max-w-3xl bg-white" aria-labelledby="titre-video">
    <h2 id="titre-video" class="font-bold">{{ __('Vidéo du produit') }}</h2>
    <p class="mt-1 text-sm text-neutral-600">{{ __('MP4 (H.264), :s secondes au plus, avec une image d’aperçu. Sur ce serveur : :n Mo au plus.', ['s' => ProductVideo::MAX_SECONDS, 'n' => intdiv(ProductVideo::uploadLimit(), 1024 * 1024)]) }}</p>
    @if ($product->video_path)
        <p class="mt-2 text-sm font-semibold">{{ __('Une vidéo est en place (:n Mo).', ['n' => number_format($product->video_size / 1048576, 1, ',', ' ')]) }}</p>
        <form method="post" action="{{ route('staff.product.video.destroy', $product->id) }}" class="mt-2">
            @csrf
            @method('DELETE')
            <button class="text-sm font-semibold text-epice underline">{{ __('Retirer la vidéo') }}</button>
        </form>
    @endif
    <form method="post" action="{{ route('staff.product.video', $product->id) }}" enctype="multipart/form-data" class="mt-3 space-y-2 text-sm">
        @csrf
        <label class="block font-semibold">{{ __('Vidéo (MP4)') }}<input type="file" name="video" accept="video/mp4" class="saisie font-normal" required></label>
        <label class="block font-semibold">{{ __('Image d’aperçu') }}<input type="file" name="poster" accept="image/jpeg,image/png,image/webp" class="saisie font-normal" required></label>
        <button class="bouton-secondaire">{{ $product->video_path ? __('Remplacer la vidéo') : __('Ajouter la vidéo') }}</button>
    </form>
</section>
