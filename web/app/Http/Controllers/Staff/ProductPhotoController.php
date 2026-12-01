<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Catalog\ProductPhotos;
use App\Domain\Catalog\ProductVideo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class ProductPhotoController extends StaffController
{
    public function __construct(private ProductPhotos $photos) {}

    public function store(Request $request, int $product): RedirectResponse
    {
        $files = $request->file('photos');
        $files = array_values(array_filter(is_array($files) ? $files : [$files], fn ($f) => $f instanceof UploadedFile));

        return $this->attempt(
            fn () => $this->photos->add($request->user()->id, $product, $files),
            count($files) > 1 ? 'Photos ajoutées.' : 'Photo ajoutée.',
        );
    }

    public function video(Request $request, int $product, ProductVideo $videos): RedirectResponse
    {
        $video = $request->file('video');
        $poster = $request->file('poster');
        if (! $video instanceof UploadedFile || ! $poster instanceof UploadedFile) {
            // Un fichier plus lourd que la limite du serveur n'arrive pas du tout.
            return back()->withErrors(['video' => __('Choisissez la vidéo et son image d’aperçu (vidéo de :n Mo au plus sur ce serveur).', ['n' => intdiv(ProductVideo::uploadLimit(), 1024 * 1024)])]);
        }

        return $this->attempt(fn () => $videos->set($request->user()->id, $product, $video, $poster), 'Vidéo ajoutée.');
    }

    public function destroyVideo(Request $request, int $product, ProductVideo $videos): RedirectResponse
    {
        return $this->attempt(fn () => $videos->remove($request->user()->id, $product), 'Vidéo retirée.');
    }

    public function main(Request $request, int $product, int $photo): RedirectResponse
    {
        return $this->attempt(
            fn () => $this->photos->makeMain($request->user()->id, $product, $photo),
            'Photo principale changée.',
        );
    }

    public function destroy(Request $request, int $product, int $photo): RedirectResponse
    {
        return $this->attempt(
            fn () => $this->photos->remove($request->user()->id, $product, $photo),
            'Photo retirée.',
        );
    }
}
