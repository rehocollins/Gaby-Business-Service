<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Catalog\AdminCatalog;
use App\Domain\Catalog\ShareText;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Prépare le partage d'un produit sur les réseaux sociaux. Rien n'est publié par
 * l'application : la personne valide elle-même dans l'application du réseau, et
 * aucun identifiant de réseau social n'est demandé.
 */
class ShareController extends StaffController
{
    public function __construct(private AdminCatalog $catalog) {}

    public function show(Request $request, int $product): Response
    {
        $data = $this->catalog->product($product);
        abort_if($data === null, 404);

        // Sans choix envoyé, tout est inclus.
        $parts = $request->query('choix') === null
            ? array_keys(ShareText::PARTS)
            : array_values(array_intersect(array_keys(ShareText::PARTS), array_filter((array) $request->query('contenu'), 'is_string')));
        $active = array_filter($data['variants'], fn (object $v) => (bool) $v->active);

        return $this->page('equipe.partager', $data + [
            'parts' => $parts,
            'text' => ShareText::build($data, $parts),
            'poster' => ShareText::poster($data, $parts),
            'noWholesale' => ! array_filter($active, fn (object $v) => $v->wholesale_price !== null),
        ]);
    }

    /** La photo au format JPEG : Instagram et TikTok n'acceptent pas toujours le WebP. */
    public function photo(int $product, int $photo): Response
    {
        $image = DB::table('product_images')->join('products', 'products.id', '=', 'product_images.product_id')
            ->whereNull('products.deleted_at')->where('product_images.id', $photo)->where('product_id', $product)
            ->first(['product_images.path', 'product_images.position', 'products.slug']);
        abort_if($image === null, 404);

        $bytes = Storage::disk((string) config('shop.photos.disk'))->get("$image->path.webp");
        $source = $bytes === null ? false : @imagecreatefromstring($bytes);
        abort_if($source === false, 404);

        // Le JPEG n'a pas de transparence : sans fond blanc, les zones transparentes sortent en noir.
        $flat = imagecreatetruecolor(imagesx($source), imagesy($source));
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $source, 0, 0, 0, 0, imagesx($source), imagesy($source));

        ob_start();
        imagejpeg($flat, null, 90);
        $jpeg = (string) ob_get_clean();

        return response($jpeg, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => "attachment; filename=\"$image->slug-$image->position.jpg\"",
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
