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

/**
 * Une vidéo par produit : MP4 (H.264), 30 Mo et 60 secondes au plus, avec une image d'aperçu.
 * La boutique ne convertit rien : le fichier est contrôlé, rangé tel quel sur le serveur, et
 * n'est chargé que si le client appuie sur lecture.
 */
final class ProductVideo
{
    public const MAX_BYTES = 30 * 1024 * 1024;

    public const MAX_SECONDS = 60;

    public function __construct(private readonly ImageRewriter $rewriter) {}

    /** La vraie limite : le serveur peut accepter moins que la boutique. */
    public static function uploadLimit(): int
    {
        $server = array_filter([ini_parse_quantity((string) ini_get('upload_max_filesize')), ini_parse_quantity((string) ini_get('post_max_size'))]);

        return (int) min(self::MAX_BYTES, ...($server ?: [self::MAX_BYTES]));
    }

    public function set(int $actorId, int $productId, UploadedFile $video, UploadedFile $poster): void
    {
        if (! $video->isValid() || $video->getSize() > self::MAX_BYTES) {
            throw new CatalogRefused(__('Vidéo non reçue ou trop lourde : :n Mo au plus sur ce serveur.', ['n' => intdiv(self::uploadLimit(), 1024 * 1024)]), 'video');
        }
        $facts = self::inspect($video->getRealPath());
        if ($facts === null || ! $facts['h264']) {
            throw new CatalogRefused('Format non accepté : il faut une vidéo MP4 encodée en H.264 (pas HEVC).', 'video');
        }
        if ($facts['seconds'] > self::MAX_SECONDS + 0.5) {
            throw new CatalogRefused(__('Vidéo trop longue : :n secondes au plus.', ['n' => self::MAX_SECONDS]), 'video');
        }
        $image = $this->rewriter->rewrite($poster, 'poster', (int) config('shop.photos.large'), (int) config('shop.photos.thumb'));

        $base = "$productId/".Str::random(40);
        $paths = ["$base.mp4", "$base-apercu.webp"];
        try {
            $old = DB::transaction(function () use ($actorId, $productId, $video, $image, $paths) {
                StaffGuard::authorize($actorId, Ability::ManageCatalog);
                $product = $this->lock($productId);
                $stream = fopen($video->getRealPath(), 'r');
                $stored = $this->disk()->put($paths[0], $stream) !== false && $this->disk()->put($paths[1], $image['large']) !== false;
                if (is_resource($stream)) {
                    fclose($stream);
                }
                if (! $stored) {
                    throw new CatalogRefused('La vidéo n’a pas pu être enregistrée. Réessayez.', 'video');
                }
                DB::table('products')->where('id', $productId)->update([
                    'video_path' => $paths[0], 'video_poster_path' => $paths[1], 'video_size' => $video->getSize(), 'updated_at' => now(),
                ]);
                AuditLog::record($actorId, 'product_video_set', 'product', $productId, null, ['size' => $video->getSize()]);

                return array_filter([$product->video_path, $product->video_poster_path]);
            });
        } catch (Throwable $e) {
            $this->disk()->delete($paths);
            throw $e;
        }
        $this->disk()->delete($old);
    }

    public function remove(int $actorId, int $productId): void
    {
        $old = DB::transaction(function () use ($actorId, $productId) {
            StaffGuard::authorize($actorId, Ability::ManageCatalog);
            $product = $this->lock($productId);
            DB::table('products')->where('id', $productId)->update(['video_path' => null, 'video_poster_path' => null, 'video_size' => null, 'updated_at' => now()]);
            AuditLog::record($actorId, 'product_video_removed', 'product', $productId);

            return array_filter([$product->video_path, $product->video_poster_path]);
        });
        $this->disk()->delete($old);
    }

    /**
     * Lit les « boîtes » d'un fichier MP4 : durée et présence d'une piste H.264.
     * shortcut: la structure est lue, pas les images ; un fichier abîmé au milieu passe.
     * À vérifier avec ffprobe si le serveur en dispose un jour.
     *
     * @return ?array{seconds: float, h264: bool} null : ce n'est pas un MP4 lisible
     */
    public static function inspect(string $path): ?array
    {
        $size = (int) filesize($path);
        $handle = fopen($path, 'rb');
        $offset = 0;
        $first = null;
        $moov = null;
        while ($offset + 8 <= $size) {
            fseek($handle, $offset);
            $header = (string) fread($handle, 8);
            $length = unpack('N', $header)[1];
            $type = substr($header, 4, 4);
            $head = 8;
            if ($length === 1) {
                $length = unpack('J', str_pad((string) fread($handle, 8), 8, "\0"))[1];
                $head = 16;
            } elseif ($length === 0) {
                $length = $size - $offset;
            }
            if ($length < $head) {
                break;
            }
            $first ??= $type;
            if ($type === 'moov' && $length - $head <= 8 * 1024 * 1024 && $length > $head) {
                $moov = (string) fread($handle, $length - $head);
            }
            $offset += $length;
        }
        fclose($handle);

        $at = $moov === null ? false : strpos($moov, 'mvhd');
        if ($first !== 'ftyp' || $at === false || strlen($moov) < $at + 40) {
            return null;
        }
        $long = ord($moov[$at + 4]) === 1;
        $scale = unpack('N', substr($moov, $at + ($long ? 24 : 16), 4))[1];
        $duration = $long ? unpack('J', substr($moov, $at + 28, 8))[1] : unpack('N', substr($moov, $at + 20, 4))[1];
        if ($scale === 0 || $duration <= 0) {
            return null;
        }

        return ['seconds' => $duration / $scale, 'h264' => str_contains($moov, 'avc1') || str_contains($moov, 'avc3')];
    }

    private function lock(int $productId): object
    {
        return DB::table('products')->where('id', $productId)->whereNull('deleted_at')->lockForUpdate()->first()
            ?? throw new CatalogRefused('Ce produit n’existe plus.');
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('shop.photos.disk'));
    }
}
