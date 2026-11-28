<?php

namespace App\Http\Requests\Me;

use App\Http\Requests\ApiRequest;
use Illuminate\Http\UploadedFile;

/**
 * PUT /me/avatar : multipart/form-data, un seul champ fichier « file ». Absent → 400. La taille (5 Mo, 413
 * file_too_large) et le format (400 unsupported_image_type) sont contrôlés par ImageUploads.
 */
final class AvatarRequest extends ApiRequest
{
    protected bool $requiresBody = false; // multipart, pas de JSON

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file'],
        ];
    }

    public function upload(): UploadedFile
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile ? $file : throw new \LogicException('Fichier validé absent.');
    }
}
