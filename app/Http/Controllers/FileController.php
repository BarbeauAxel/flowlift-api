<?php

namespace App\Http\Controllers;

use App\OpenApi\ApiOperation;
use App\OpenApi\ContractTransformer;
use App\Services\Storage\FileStorage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * GET /files/{key} : fichiers envoyés (images WebP), servis sans authentification depuis le stockage local,
 * comme le service statique de la version C#. Les clés sont uniques et les fichiers immuables : cache d'un an.
 * Un chemin hors du dossier de stockage, ou un fichier absent, donne 404.
 */
final class FileController extends Controller
{
    #[ApiOperation(id: 'GetFile', tag: 'Files', summary: 'Fichier envoyé (image WebP), sans authentification, avec un cache d\'un an (immutable).', responses: [200 => ContractTransformer::FILE], errors: [404 => []])]
    public function __invoke(string $key, FileStorage $storage): BinaryFileResponse
    {
        try {
            $exists = $storage->exists($key);
        } catch (InvalidArgumentException) {
            $exists = false;
        }

        if (! $exists) {
            throw new NotFoundHttpException;
        }

        return response()->file($storage->path($key), [
            'Content-Type' => str_ends_with($key, '.webp') ? 'image/webp' : 'application/octet-stream',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
