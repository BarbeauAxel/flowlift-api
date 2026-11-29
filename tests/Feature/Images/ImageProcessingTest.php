<?php

use App\Models\User;
use App\Services\Images\ImageProcessor;
use Tests\Support\TestImages;

/*
| Chaîne de traitement des images (ImageProcessingTests en C#), vérifiée sur le fichier réellement stocké après
| PUT /me/avatar, et règles transversales sans test en C# (40 mégapixels, orientations EXIF 2 à 8, WebP 80).
*/

function storedAvatar(string $userId): string
{
    return storedFile(User::query()->findOrFail($userId)->avatarPicture()->firstOrFail()->path);
}

/** Couleur dominante d'un pixel (WebP avec perte : pas la valeur exacte). @param array{0: int, 1: int, 2: int} $rgb */
function dominant(array $rgb): string
{
    [$r, $g, $b] = $rgb;

    return match (true) {
        $r > 200 && $g > 200 && $b < 80 => 'yellow',
        $r > 200 && $g < 80 && $b < 80 => 'red',
        $g > 150 && $r < 80 && $b < 80 => 'green',
        $b > 200 && $r < 80 && $g < 80 => 'blue',
        default => sprintf('autre(%d,%d,%d)', $r, $g, $b),
    };
}

/**
 * JPEG 200×100 en quatre quadrants (haut-gauche rouge, haut-droite vert, bas-gauche bleu, bas-droite jaune),
 * avec le même bloc EXIF que TestImages::jpegWithExif : chaque orientation donne une disposition distincte.
 */
function quadrantJpegWithExif(int $orientation): string
{
    $image = new Imagick;
    $image->newImage(200, 100, new ImagickPixel('yellow'));
    foreach ([['red', 0, 0], ['lime', 100, 0], ['blue', 0, 50]] as [$color, $x, $y]) {
        $draw = new ImagickDraw;
        $draw->setFillColor(new ImagickPixel($color));
        $draw->rectangle($x, $y, $x + 99, $y + 49);
        $image->drawImage($draw);
    }
    $image->setImageFormat('jpeg');
    $image->setImageCompressionQuality(95);
    $jpeg = $image->getImagesBlob();
    $withExif = TestImages::jpegWithExif($orientation);

    // Même segment APP1 (EXIF + GPS) que TestImages::jpegWithExif, inséré dans le JPEG à quadrants.
    $app1Length = unpack('n', substr($withExif, 4, 2))[1];

    return substr($jpeg, 0, 2).substr($withExif, 2, 2 + $app1Length).substr($jpeg, 2);
}

// Porté : Gps_metadata_is_removed_orientation_applied_and_output_is_webp
it('removes the GPS metadata, applies the orientation and outputs WebP', function () {
    $auth = registerUser();
    // Photo 200×100 (gauche rouge, droite bleue), orientation EXIF 6 : à afficher tournée de 90° horaire.
    $input = TestImages::jpegWithExif(6);
    expect($input)->toContain("Exif\x00\x00")->toContain(TestImages::GPS_SECONDS_RATIONAL);
    $source = new Imagick;
    $source->readImageBlob($input);
    expect($source->getImageOrientation())->toBe(Imagick::ORIENTATION_RIGHTTOP); // l'EXIF est bien lisible avant
    expect($source->getImageProperty('exif:GPSLatitude'))->not->toBeFalse(); // GPS présent avant

    uploadImage('/me/avatar', $input, $auth['accessToken'], 'IMG_0001.jpg', 'image/jpeg')->assertOk();

    $stored = storedAvatar($auth['user']['id']);
    // WebP, sans aucun bloc de métadonnées.
    expect(substr($stored, 0, 4))->toBe('RIFF')
        ->and(substr($stored, 8, 4))->toBe('WEBP')
        ->and($stored)->not->toContain('Exif')->not->toContain('EXIF')->not->toContain('XMP ')->not->toContain('ICCP')
        ->and($stored)->not->toContain(TestImages::GPS_SECONDS_RATIONAL);
    // Orientation appliquée : 100×200, la moitié gauche (rouge) est devenue la moitié haute.
    expect(TestImages::size($stored))->toBe([100, 200])
        ->and(dominant(TestImages::pixel($stored, 50, 40)))->toBe('red')
        ->and(dominant(TestImages::pixel($stored, 50, 160)))->toBe('blue');
    $output = new Imagick;
    $output->readImageBlob($stored);
    expect($output->getImageOrientation())->toBeIn([Imagick::ORIENTATION_UNDEFINED, Imagick::ORIENTATION_TOPLEFT])
        ->and($output->getImageProperty('exif:GPSLatitude'))->toBeFalse(); // GPS absent après
});

// Ajouté (règle sans test en C#) : les 8 orientations EXIF (rotations et miroirs) sont appliquées.
it('applies the EXIF orientation {0}', function (int $orientation, array $size, array $corners) {
    $auth = registerUser();

    uploadImage('/me/avatar', quadrantJpegWithExif($orientation), $auth['accessToken'], 'photo.jpg', 'image/jpeg')->assertOk();

    $stored = storedAvatar($auth['user']['id']);
    [$width, $height] = TestImages::size($stored);
    $actual = array_map(fn (array $point): string => dominant(TestImages::pixel($stored, $point[0], $point[1])), [
        [10, 10], [$width - 11, 10], [10, $height - 11], [$width - 11, $height - 11],
    ]);
    expect([$width, $height])->toBe($size)
        ->and($actual)->toBe($corners); // haut-gauche, haut-droite, bas-gauche, bas-droite
})->with([
    '1 normale' => [1, [200, 100], ['red', 'green', 'blue', 'yellow']],
    '2 miroir horizontal' => [2, [200, 100], ['green', 'red', 'yellow', 'blue']],
    '3 180°' => [3, [200, 100], ['yellow', 'blue', 'green', 'red']],
    '4 miroir vertical' => [4, [200, 100], ['blue', 'yellow', 'red', 'green']],
    '5 transposition' => [5, [100, 200], ['red', 'blue', 'green', 'yellow']],
    '6 90° horaire' => [6, [100, 200], ['blue', 'red', 'yellow', 'green']],
    '7 transposition inverse' => [7, [100, 200], ['yellow', 'green', 'blue', 'red']],
    '8 90° anti-horaire' => [8, [100, 200], ['green', 'yellow', 'red', 'blue']],
]);

// Porté : Avatar_is_resized_to_512_px_on_its_longest_side
it('resizes the avatar to 512 px on its longest side', function () {
    $auth = registerUser();

    uploadImage('/me/avatar', TestImages::png(2000, 1000), $auth['accessToken'], 'grand.png', 'image/png')->assertOk();

    expect(TestImages::size(storedAvatar($auth['user']['id'])))->toBe([512, 256]);
});

// Ajouté : 1024 px pour les autres images (exercices, séances), WebP qualité 80.
it('resizes other images to 1024 px and encodes WebP at quality 80', function () {
    $processor = new ImageProcessor;

    $output = $processor->process(TestImages::png(3000, 1500), ImageProcessor::DEFAULT);
    $image = new Imagick;
    $image->readImageBlob($output);

    expect(TestImages::size($output))->toBe([1024, 512])
        ->and($image->getImageFormat())->toBe('WEBP')
        ->and(ImageProcessor::WEBP_QUALITY)->toBe(80);
});

// Porté : Small_image_is_not_enlarged
it('does not enlarge a small image', function () {
    $auth = registerUser();

    uploadImage('/me/avatar', TestImages::png(120, 80), $auth['accessToken'], 'petit.png', 'image/png')->assertOk();

    expect(TestImages::size(storedAvatar($auth['user']['id'])))->toBe([120, 80]);
});

// Porté : Corrupted_file_with_valid_signature_returns_400
it('returns 400 for a corrupted file with a valid signature', function () {
    $auth = registerUser();

    assertProblem(uploadImage('/me/avatar', TestImages::corruptedPng(), $auth['accessToken'], 'casse.png', 'image/png'), 400, 'unsupported_image_type');
});

// Porté : Truncated_image_returns_400 (PNG), plus JPEG et WebP tronqués (ajouté)
it('returns 400 for a truncated {0} image', function (string $format) {
    $auth = registerUser();
    $bytes = TestImages::encode($format, 400, 400);

    assertProblem(uploadImage('/me/avatar', substr($bytes, 0, intdiv(strlen($bytes), 2)), $auth['accessToken'], 'coupe.bin'), 400, 'unsupported_image_type');
})->with(['png', 'jpeg', 'webp']);

// Porté : Gif_is_refused_even_though_it_decodes
it('refuses a GIF even though it decodes', function () {
    $auth = registerUser();

    assertProblem(uploadImage('/me/avatar', TestImages::gif(), $auth['accessToken'], 'anim.gif', 'image/gif'), 400, 'unsupported_image_type');
});

// Ajouté (règle sans test en C#) : au-delà de 40 mégapixels, refus avant le décodage complet. L'en-tête seul
// suffit : ces fichiers ne contiennent aucune donnée d'image décodable.
it('refuses images over 40 megapixels before decoding', function () {
    expect(ImageProcessor::exceedsPixelLimit(TestImages::pngHeader(8000, 5000)))->toBeFalse() // 40 000 000 : la limite
        ->and(ImageProcessor::exceedsPixelLimit(TestImages::pngHeader(8001, 5000)))->toBeTrue()
        ->and(ImageProcessor::exceedsPixelLimit(TestImages::pngHeader(100000, 100000)))->toBeTrue();

    $auth = registerUser();
    $started = microtime(true);
    assertProblem(uploadImage('/me/avatar', TestImages::pngHeader(100000, 100000), $auth['accessToken']), 400, 'unsupported_image_type');
    expect(microtime(true) - $started)->toBeLessThan(2.0); // 10 milliards de pixels jamais alloués
});
