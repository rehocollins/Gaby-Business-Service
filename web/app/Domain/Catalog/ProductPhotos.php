<?php

namespace App\Domain\Catalog;

use App\Domain\Staff\Ability;
use App\Domain\Staff\AuditLog;
use App\Domain\Staff\StaffGuard;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Photos des produits, rangées sur le serveur. Le fichier envoyé n'est JAMAIS
 * gardé : l'image est relue puis réécrite en WebP. Ce qui n'est pas une image
 * disparaît, et les informations cachées aussi (lieu, appareil, date).
 */
final class ProductPhotos
{
    private const TYPES = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'];

    private const TOO_HEAVY = 'photo trop lourde.';

    /** @return array{thumb: string, large: string} adresses relatives : valables quelle que soit l'adresse du site */
    public static function urls(string $path): array
    {
        $disk = Storage::disk((string) config('shop.photos.disk'));

        return ['thumb' => $disk->url("$path-mini.webp"), 'large' => $disk->url("$path.webp")];
    }

    /**
     * Tout ou rien : une seule photo refusée annule l'envoi entier.
     *
     * @param  list<UploadedFile>  $files
     */
    public function add(int $actorId, int $productId, array $files): int
    {
        $max = (int) config('shop.photos.max_per_product');
        if ($files === []) {
            throw new CatalogRefused('Choisissez au moins une photo.', 'photos');
        }
        if (count($files) > $max) {
            throw new CatalogRefused("$max photos au plus par produit.", 'photos');
        }
        // Préparées avant la transaction : le travail sur les images ne bloque personne.
        $prepared = array_map($this->prepare(...), $files);
        $written = [];

        try {
            return DB::transaction(function () use ($actorId, $productId, $prepared, $max, &$written) {
                StaffGuard::authorize($actorId, Ability::ManageCatalog);
                $this->lockProduct($productId);

                $images = DB::table('product_images')->where('product_id', $productId);
                $left = $max - (clone $images)->count();
                if (count($prepared) > $left) {
                    throw new CatalogRefused("$max photos au plus par produit : il reste $left place(s).", 'photos');
                }
                $position = (int) $images->max('position');

                $names = [];
                foreach ($prepared as $image) {
                    $path = "$productId/".Str::random(40);   // nom choisi par le serveur
                    foreach (["$path.webp" => $image['large'], "$path-mini.webp" => $image['thumb']] as $file => $bytes) {
                        $written[] = $file;
                        if ($this->disk()->put($file, $bytes) === false) {
                            throw new CatalogRefused('La photo n’a pas pu être enregistrée. Réessayez.', 'photos');
                        }
                    }
                    DB::table('product_images')->insert([
                        'product_id' => $productId, 'path' => $path, 'width' => $image['width'], 'height' => $image['height'],
                        'position' => ++$position, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $names[] = $path;
                }
                AuditLog::record($actorId, 'product_photos_added', 'product', $productId, null, ['photos' => $names]);

                return count($names);
            });   // un seul essai : des fichiers sont écrits pendant la transaction
        } catch (Throwable $e) {
            $this->disk()->delete($written);
            throw $e;
        }
    }

    public function remove(int $actorId, int $productId, int $imageId): void
    {
        $path = DB::transaction(function () use ($actorId, $productId, $imageId) {
            StaffGuard::authorize($actorId, Ability::ManageCatalog);
            $this->lockProduct($productId);
            $image = $this->image($productId, $imageId);
            DB::table('product_images')->where('id', $imageId)->delete();
            AuditLog::record($actorId, 'product_photo_removed', 'product', $productId, ['photos' => [$image->path]], null);

            return $image->path;
        }, 3);

        // Après validation seulement : un échec ne laisse jamais une ligne sans fichier.
        $this->disk()->delete(["$path.webp", "$path-mini.webp"]);
    }

    public function makeMain(int $actorId, int $productId, int $imageId): void
    {
        DB::transaction(function () use ($actorId, $productId, $imageId) {
            StaffGuard::authorize($actorId, Ability::ManageCatalog);
            $this->lockProduct($productId);
            $image = $this->image($productId, $imageId);

            $others = DB::table('product_images')->where('product_id', $productId)->where('id', '!=', $imageId)
                ->orderBy('position')->orderBy('id')->pluck('id')->all();
            foreach ([$imageId, ...$others] as $position => $id) {
                DB::table('product_images')->where('id', $id)->update(['position' => $position + 1]);
            }
            AuditLog::record($actorId, 'product_photo_main', 'product', $productId, null, ['photos' => [$image->path]]);
        }, 3);
    }

    /** @return array{large: string, thumb: string, width: int, height: int} */
    private function prepare(UploadedFile $file): array
    {
        $label = '« '.mb_substr($file->getClientOriginalName(), 0, 60).' » : ';
        $refuse = fn (string $why) => throw new CatalogRefused($label.$why, 'photos');

        if (! $file->isValid()) {
            $refuse(in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? self::TOO_HEAVY : 'l’envoi a échoué.');
        }
        if ($file->getSize() > (int) config('shop.photos.max_bytes')) {
            $refuse(self::TOO_HEAVY);
        }
        // Le contenu décide du type, jamais le nom du fichier.
        $info = @getimagesize($file->getRealPath());
        if ($info === false || ! isset(self::TYPES[$info[2]])) {
            $refuse('format non accepté (JPEG, PNG ou WebP seulement).');
        }
        [$width, $height] = $info;
        if (min($width, $height) < (int) config('shop.photos.min_side')) {
            $refuse('photo trop petite.');
        }
        if ($width * $height > (int) config('shop.photos.max_pixels')) {
            $refuse('photo trop grande (trop de pixels). Réduisez-la avant l’envoi.');
        }
        $this->allowMemory();
        $source = @(self::TYPES[$info[2]])($file->getRealPath());
        if (! $source instanceof GdImage) {
            $refuse('image illisible.');
        }

        // Réduite d'abord, pivotée ensuite : la rotation coûte alors peu de mémoire.
        $large = $this->orient($this->resize($source, (int) config('shop.photos.large')), $file->getRealPath(), $info[2]);
        unset($source);
        $thumb = $this->resize($large, (int) config('shop.photos.thumb'));

        return ['large' => $this->encode($large), 'thumb' => $this->encode($thumb), 'width' => imagesx($large), 'height' => imagesy($large)];
    }

    /** Ne grandit jamais une image. Les zones transparentes deviennent blanches. */
    private function resize(GdImage $source, int $side): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $side / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $canvas;
    }

    /** Un téléphone enregistre souvent la photo couchée et note comment la redresser. */
    private function orient(GdImage $image, string $path, int $type): GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $image;
        }
        $orientation = (int) ((@exif_read_data($path) ?: [])['Orientation'] ?? 1);

        $image = match ($orientation) {
            3, 4 => imagerotate($image, 180, 0),
            5, 6 => imagerotate($image, -90, 0),
            7, 8 => imagerotate($image, 90, 0),
            default => $image,
        };
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }

    private function encode(GdImage $image): string
    {
        ob_start();
        imagewebp($image, null, (int) config('shop.photos.quality'));

        return (string) ob_get_clean();
    }

    /** Une photo de 30 millions de pixels occupe environ 150 Mo une fois ouverte. */
    private function allowMemory(): void
    {
        $limit = ini_get('memory_limit');
        if ($limit !== '-1' && ini_parse_quantity((string) $limit) < 384 * 1024 * 1024) {
            ini_set('memory_limit', '384M');
        }
    }

    private function lockProduct(int $productId): void
    {
        if (! DB::table('products')->where('id', $productId)->whereNull('deleted_at')->lockForUpdate()->first()) {
            throw new CatalogRefused('Ce produit n’existe plus.', 'photos');
        }
    }

    private function image(int $productId, int $imageId): object
    {
        return DB::table('product_images')->where('id', $imageId)->where('product_id', $productId)->first()
            ?? throw new CatalogRefused('Cette photo n’existe plus.', 'photos');
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('shop.photos.disk'));
    }
}
