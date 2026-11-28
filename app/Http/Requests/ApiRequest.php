<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;

/**
 * Base des requêtes de l'API. Les champs sont en camelCase, comme dans le JSON (jamais de snake_case ici).
 *
 * Pour POST, PUT et PATCH, le corps est obligatoire (sauf si $requiresBody vaut false) :
 * - absent, vide ou « null » → 400 de validation, clé « » : « Le corps de la requête est obligatoire. » ;
 * - présent mais pas en JSON → 415.
 * Les erreurs sont rendues au format de la version C# (voir ProblemRenderer::validation).
 */
abstract class ApiRequest extends FormRequest
{
    public const BODY_REQUIRED = 'Le corps de la requête est obligatoire.';

    protected bool $requiresBody = true;

    public function authorize(): bool
    {
        return true; // les droits sont vérifiés par les Policies et les Actions
    }

    protected function prepareForValidation(): void
    {
        if (! $this->requiresBody || ! in_array($this->getMethod(), ['POST', 'PUT', 'PATCH'], true)) {
            return;
        }

        $content = trim($this->getContent());
        if ($content !== '' && ! $this->isJson()) {
            throw new UnsupportedMediaTypeHttpException;
        }

        if ($content === '' || $content === 'null') {
            throw ValidationException::withMessages(['' => self::BODY_REQUIRED]);
        }
    }
}
