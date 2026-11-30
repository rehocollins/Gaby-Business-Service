<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Catalog\ProductPhotos;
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
