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

/** L'image d'une catégorie, affichée en bannière dans la boutique. Une seule par catégorie. */
final class CategoryImage
{
    public function __construct(private readonly ImageRewriter $rewriter) {}

    /** Ajoute ou remplace. */
    public function set(int $actorId, int $categoryId, UploadedFile $file): void
    {
        $image = $this->rewriter->rewrite($file, 'image', (int) config('shop.category_images.large'), (int) config('shop.category_images.thumb'));
        $path = "categories/$categoryId/".Str::random(40);

        try {
            $old = DB::transaction(function () use ($actorId, $categoryId, $image, $path) {
                StaffGuard::authorize($actorId, Ability::ManageCatalog);
                $category = $this->lock($categoryId);
                foreach (["$path.webp" => $image['large'], "$path-mini.webp" => $image['thumb']] as $name => $bytes) {
                    if ($this->disk()->put($name, $bytes) === false) {
                        throw new CatalogRefused('L’image n’a pas pu être enregistrée. Réessayez.', 'image');
                    }
                }
                DB::table('categories')->where('id', $categoryId)->update(['image_path' => $path, 'updated_at' => now()]);
                AuditLog::record($actorId, 'category_image_set', 'category', $categoryId, ['image' => $category->image_path], ['image' => $path]);

                return $category->image_path;
            });   // un seul essai : des fichiers sont écrits pendant la transaction
        } catch (Throwable $e) {
            $this->delete($path);
            throw $e;
        }
        $this->delete($old);   // après validation seulement
    }

    public function remove(int $actorId, int $categoryId): void
    {
        $old = DB::transaction(function () use ($actorId, $categoryId) {
            StaffGuard::authorize($actorId, Ability::ManageCatalog);
            $category = $this->lock($categoryId);
            if ($category->image_path !== null) {
                DB::table('categories')->where('id', $categoryId)->update(['image_path' => null, 'updated_at' => now()]);
                AuditLog::record($actorId, 'category_image_removed', 'category', $categoryId, ['image' => $category->image_path], null);
            }

            return $category->image_path;
        }, 3);
        $this->delete($old);
    }

    /** Efface les fichiers d'une image qui n'est plus utilisée. */
    public function delete(?string $path): void
    {
        if ($path !== null) {
            $this->disk()->delete(["$path.webp", "$path-mini.webp"]);
        }
    }

    private function lock(int $categoryId): object
    {
        return DB::table('categories')->where('id', $categoryId)->lockForUpdate()->first()
            ?? throw new CatalogRefused('Cette catégorie n’existe plus.', 'image');
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('shop.photos.disk'));
    }
}
