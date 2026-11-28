<?php

namespace App\Services\Images;

use App\Exceptions\PayloadTooLargeException;
use App\Services\Storage\FileStorage;
use Illuminate\Http\UploadedFile;

/**
 * Chaîne commune à toutes les images envoyées : taille (5 Mo), traitement (ImageProcessor), stockage.
 */
final class ImageUploads
{
    /** Limite de la requête entière (fichier + enveloppe multipart) : 5 Mo + 64 Ko. */
    public const MAX_REQUEST_BYTES = ImageProcessor::MAX_UPLOAD_BYTES + 64 * 1024;

    public function __construct(
        private readonly ImageProcessor $processor,
        private readonly FileStorage $storage,
    ) {}

    /** Clé du fichier WebP stocké. */
    public function save(UploadedFile $file, int $maxDimension): string
    {
        if ($file->getSize() > ImageProcessor::MAX_UPLOAD_BYTES) {
            throw new PayloadTooLargeException("L'image ne doit pas dépasser 5 Mo.", 'file_too_large');
        }

        $content = $file->getContent();

        return $this->storage->save($this->processor->process($content, $maxDimension));
    }
}
