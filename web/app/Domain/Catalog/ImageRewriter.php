<?php

namespace App\Domain\Catalog;

use GdImage;
use Illuminate\Http\UploadedFile;

/**
 * Contrôles et réécriture de toute image envoyée par l'équipe. Le fichier envoyé
 * n'est JAMAIS gardé : l'image est relue puis réécrite en WebP. Ce qui n'est pas
 * une image disparaît, et les informations cachées aussi (lieu, appareil, date).
 */
final class ImageRewriter
{
    private const TYPES = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'];

    private const TOO_HEAVY = 'image trop lourde.';

    /**
     * @param  string  $field  champ du formulaire qui recevra le message de refus
     * @return array{large: string, thumb: string, width: int, height: int} contenus WebP et taille de la grande version
     */
    public function rewrite(UploadedFile $file, string $field, int $largeSide, int $thumbSide): array
    {
        $label = '« '.mb_substr($file->getClientOriginalName(), 0, 60).' » : ';
        $refuse = fn (string $why) => throw new CatalogRefused($label.__($why), $field);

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
            $refuse('image trop petite.');
        }
        if ($width * $height > (int) config('shop.photos.max_pixels')) {
            $refuse('image trop grande (trop de pixels). Réduisez-la avant l’envoi.');
        }
        $this->allowMemory();
        $source = @(self::TYPES[$info[2]])($file->getRealPath());
        if (! $source instanceof GdImage) {
            $refuse('image illisible.');
        }

        // Réduite d'abord, pivotée ensuite : la rotation coûte alors peu de mémoire.
        $large = $this->orient($this->resize($source, $largeSide), $file->getRealPath(), $info[2]);
        unset($source);
        $thumb = $this->resize($large, $thumbSide);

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

    /** Une image de 30 millions de pixels occupe environ 150 Mo une fois ouverte. */
    private function allowMemory(): void
    {
        $limit = ini_get('memory_limit');
        if ($limit !== '-1' && ini_parse_quantity((string) $limit) < 384 * 1024 * 1024) {
            ini_set('memory_limit', '384M');
        }
    }
}
