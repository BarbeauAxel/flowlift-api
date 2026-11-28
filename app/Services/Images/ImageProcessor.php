<?php

namespace App\Services\Images;

use App\Exceptions\BadRequestException;
use Imagick;
use Intervention\Image\Drivers\Imagick\Driver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Throwable;

/**
 * Normalise toute image reçue avant stockage (SkiaImageProcessor en C#, docs/spec/00-conventions.md, Images) :
 * 1. format par signature (JPEG, PNG, WebP uniquement), jamais par le nom ni le Content-Type ;
 * 2. au-delà de 40 mégapixels : refus AVANT le décodage (dimensions lues dans l'en-tête) ;
 * 3. décodage complet (fichier tronqué ou corrompu refusé) ;
 * 4. rotation ou miroir selon l'orientation EXIF (les 8 cas) ;
 * 5. redimensionnement au plus $maxDimension px sur le côté le plus long (Mitchell), jamais d'agrandissement ;
 * 6. réencodage WebP qualité 80, sans aucune métadonnée (EXIF, GPS, XMP, profil).
 * Intervention Image 3, pilote Imagick.
 */
final class ImageProcessor
{
    public const AVATAR = 512;

    public const DEFAULT = 1024;

    /** Taille maximale d'un fichier envoyé (5 Mo). */
    public const MAX_UPLOAD_BYTES = 5 * 1024 * 1024;

    /** Au-delà, refus avant décodage : une petite image compressée peut cacher des milliards de pixels. */
    public const MAX_PIXELS = 40_000_000;

    public const WEBP_QUALITY = 80;

    /** Image WebP prête à stocker. */
    public function process(string $input, int $maxDimension): string
    {
        $format = ImageSignature::detect($input) ?? throw self::unsupported();

        if (self::exceedsPixelLimit($input)) {
            throw self::unsupported();
        }

        // ImageMagick complète un JPEG tronqué au lieu de le refuser : le marqueur de fin d'image doit suivre le
        // dernier segment de données (les miniatures EXIF ont les leurs, plus tôt dans le fichier).
        if ($format === 'image/jpeg' && ! self::hasCompleteJpegData($input)) {
            throw self::unsupported();
        }

        try {
            $image = (new ImageManager(new Driver, autoOrientation: true, strip: true))->read($input);
            $this->resize($image, $maxDimension);

            return (string) $image->toWebp(quality: self::WEBP_QUALITY, strip: true);
        } catch (Throwable) {
            throw self::unsupported(); // fichier tronqué ou corrompu
        }
    }

    /** Vrai si les dimensions annoncées par l'en-tête dépassent 40 mégapixels (ou sont illisibles). */
    public static function exceedsPixelLimit(string $input): bool
    {
        $size = @getimagesizefromstring($input);
        if ($size === false || $size[0] <= 0 || $size[1] <= 0) {
            return true;
        }

        return $size[0] * $size[1] > self::MAX_PIXELS;
    }

    private static function hasCompleteJpegData(string $input): bool
    {
        $lastScan = strrpos($input, "\xFF\xDA");
        $end = strrpos($input, "\xFF\xD9");

        return $lastScan !== false && $end !== false && $end > $lastScan;
    }

    /** Ré-échantillonnage cubique Mitchell, dimensions arrondies comme en C#. */
    private function resize(ImageInterface $image, int $maxDimension): void
    {
        $width = $image->width();
        $height = $image->height();
        $longest = max($width, $height);
        if ($longest <= $maxDimension) {
            return;
        }

        $scale = $maxDimension / $longest;
        /** @var Imagick $native */
        $native = $image->core()->native();
        $native->resizeImage(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), Imagick::FILTER_MITCHELL, 1);
    }

    public static function unsupported(): BadRequestException
    {
        return new BadRequestException('Image illisible ou format non pris en charge : JPEG, PNG ou WebP uniquement.', 'unsupported_image_type');
    }
}
