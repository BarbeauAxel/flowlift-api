<?php

namespace Tests\Support;

use Imagick;
use ImagickDraw;
use ImagickPixel;

/**
 * Images de test, portage de TestImages.cs (csharp-v1) : vraies images générées (Imagick au lieu de SkiaSharp),
 * avec ou sans bloc EXIF (orientation + position GPS). Le bloc EXIF/TIFF est construit octet pour octet comme
 * dans la version C# (BuildTiff), comme celui d'une photo de téléphone.
 */
final class TestImages
{
    /** Latitude GPS factice (48° 51' 29,58" N) : 2958/100 secondes, cherchée octet par octet. */
    public const GPS_SECONDS_RATIONAL = "\x8E\x0B\x00\x00\x64\x00\x00\x00";

    /** Image unie $width×$height : moitié gauche rouge, droite bleue, dans le format demandé (png, jpeg, webp). */
    public static function encode(string $format, int $width = 200, int $height = 100): string
    {
        $image = new Imagick;
        $image->newImage($width, $height, new ImagickPixel('blue'));
        $draw = new ImagickDraw;
        $draw->setFillColor(new ImagickPixel('red'));
        $draw->rectangle(0, 0, intdiv($width, 2) - 1, $height - 1);
        $image->drawImage($draw);
        $image->setImageFormat($format);
        $image->setImageCompressionQuality(90);
        $image->stripImage();

        return $image->getImagesBlob();
    }

    public static function png(int $width = 200, int $height = 100): string
    {
        return self::encode('png', $width, $height);
    }

    /** JPEG avec un segment APP1 EXIF : orientation et position GPS (comme une photo de téléphone). */
    public static function jpegWithExif(int $orientation, int $width = 200, int $height = 100): string
    {
        $jpeg = self::encode('jpeg', $width, $height);
        $tiff = self::buildTiff($orientation);
        $app1 = "\xFF\xE1".pack('n', 2 + 6 + strlen($tiff))."Exif\x00\x00".$tiff;

        // Juste après le marqueur SOI (FF D8).
        return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
    }

    /** Signature PNG valide suivie d'octets sans signification : se reconnaît mais ne se décode pas. */
    public static function corruptedPng(): string
    {
        return substr(self::png(), 0, 16).str_repeat("\xAB", 2048);
    }

    /** GIF 1×1 valide (refusé : seuls JPEG, PNG et WebP sont acceptés). */
    public static function gif(): string
    {
        return 'GIF89a'."\x01\x00\x01\x00\x00\x00\x00\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x44\x01\x00\x3B";
    }

    /**
     * En-tête PNG seul (signature + IHDR avec CRC valide) annonçant $width×$height : les dimensions se lisent
     * sans rien décoder (test de la limite de 40 mégapixels).
     */
    public static function pngHeader(int $width, int $height): string
    {
        $ihdr = 'IHDR'.pack('NN', $width, $height)."\x08\x02\x00\x00\x00";

        return "\x89PNG\r\n\x1A\n".pack('N', 13).$ihdr.pack('N', crc32($ihdr)).str_repeat("\x00", 64);
    }

    /** Couleur du pixel ($x, $y) d'une image encodée : [rouge, vert, bleu] de 0 à 255. */
    public static function pixel(string $bytes, int $x, int $y): array
    {
        $image = new Imagick;
        $image->readImageBlob($bytes);
        $color = $image->getImagePixelColor($x, $y)->getColor();

        return [$color['r'], $color['g'], $color['b']];
    }

    /** @return array{0: int, 1: int} largeur et hauteur d'une image encodée */
    public static function size(string $bytes): array
    {
        $image = new Imagick;
        $image->readImageBlob($bytes);

        return [$image->getImageWidth(), $image->getImageHeight()];
    }

    /** TIFF petit-boutiste : IFD0 (Orientation, pointeur GPS) puis IFD GPS (LatitudeRef, Latitude). */
    private static function buildTiff(int $orientation): string
    {
        $ifd0 = 8;
        $gpsIfd = $ifd0 + 2 + (2 * 12) + 4;          // 38
        $latitudeData = $gpsIfd + 2 + (2 * 12) + 4;  // 68

        $entry = fn (int $tag, int $type, int $count, int $value): string => pack('vvVV', $tag, $type, $count, $value);

        return 'II'.pack('vV', 42, $ifd0)
            .pack('v', 2)
            .$entry(0x0112, 3, 1, $orientation)      // Orientation (SHORT)
            .$entry(0x8825, 4, 1, $gpsIfd)           // GPSInfo (LONG)
            .pack('V', 0)
            .pack('v', 2)
            .$entry(0x0001, 2, 2, ord('N'))          // GPSLatitudeRef "N\0"
            .$entry(0x0002, 5, 3, $latitudeData)     // GPSLatitude (3 RATIONAL)
            .pack('V', 0)
            .pack('VV', 48, 1)
            .pack('VV', 51, 1)
            .self::GPS_SECONDS_RATIONAL;
    }
}
