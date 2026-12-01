<?php

namespace App\Domain\Catalog;

use App\Domain\Staff\Ability;
use App\Domain\Staff\AuditLog;
use App\Domain\Staff\StaffGuard;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Photos des produits, rangées sur le serveur, après contrôle et réécriture ([ImageRewriter]). */
final class ProductPhotos
{
    public function __construct(private readonly ImageRewriter $rewriter) {}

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
            throw new CatalogRefused(__(':max photos au plus par produit.', ['max' => $max]), 'photos');
        }
        // Préparées avant la transaction : le travail sur les images ne bloque personne.
        $prepared = array_map(fn (UploadedFile $file) => $this->rewriter->rewrite(
            $file, 'photos', (int) config('shop.photos.large'), (int) config('shop.photos.thumb')), $files);
        $written = [];

        try {
            return DB::transaction(function () use ($actorId, $productId, $prepared, $max, &$written) {
                StaffGuard::authorize($actorId, Ability::ManageCatalog);
                $this->lockProduct($productId);

                $images = DB::table('product_images')->where('product_id', $productId);
                $left = $max - (clone $images)->count();
                if (count($prepared) > $left) {
                    throw new CatalogRefused(__(':max photos au plus par produit : il reste :n place(s).', ['max' => $max, 'n' => $left]), 'photos');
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
