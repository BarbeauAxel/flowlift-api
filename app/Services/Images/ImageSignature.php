<?php

namespace App\Services\Images;

/**
 * Reconnaît JPEG, PNG et WebP à leurs premiers octets (signature), indépendamment du nom ou du Content-Type.
 */
final class ImageSignature
{
    /** Le type MIME réel, ou null si ce n'est pas une image acceptée (GIF, BMP, texte…). */
    public static function detect(string $header): ?string
    {
        return match (true) {
            str_starts_with($header, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($header, "\x89PNG\r\n\x1A\n") => 'image/png',
            strlen($header) >= 12 && str_starts_with($header, 'RIFF') && substr($header, 8, 4) === 'WEBP' => 'image/webp',
            default => null,
        };
    }
}
