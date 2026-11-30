<?php

namespace App\OpenApi;

use Dedoc\Scramble\Support\Generator\Header;
use Dedoc\Scramble\Support\Generator\InfoObject;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecurityRequirement;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Tag;
use Dedoc\Scramble\Support\RouteInfo;
use LogicException;

/**
 * Construit docs/openapi.json à partir de l'export Scramble (php artisan scramble:export) :
 * - Scramble découvre les routes et leurs paramètres de chemin ;
 * - #[ApiOperation] sur chaque méthode de contrôleur donne le reste (identifiant, corps, paramètres de requête,
 *   réponses, codes d'erreur), avec les schémas de App\OpenApi\Schemas ;
 * - les réponses communes (401, 400, 413, 415, 429) sont déduites des middlewares de la route.
 *
 * Une route documentée sans #[ApiOperation] fait échouer l'export.
 */
final class ContractTransformer
{
    public const BEARER = 'Bearer';

    public const PROBLEM_JSON = 'application/problem+json';

    /** Réponse de succès : un fichier (GET /files/{key}). */
    public const FILE = '@file';

    /** Réponse de succès : texte brut (GET /health). */
    public const TEXT = '@text';

    private const TAGS = [
        'Auth' => 'Inscription, connexion, jetons (anonymes, limités en débit).',
        'Me' => 'Profil, mot de passe, avatar, mesures, statistiques, suppression du compte.',
        'Exercises' => 'Bibliothèque d\'exercices : visibilité, likes, image, dernière performance.',
        'Tags' => 'Libellés (globaux et personnels).',
        'Metrics' => 'Métriques mesurables sur une série.',
        'Workouts' => 'Programmes : lignes, durée estimée, fork, likes, prochain programme.',
        'Sessions' => 'Séances : synchronisation hors ligne, lecture, photo, calendrier, semaine.',
        'Files' => 'Fichiers envoyés (images WebP), servis sans authentification.',
        'Health' => 'Santé de l\'API (base de données joignable).',
        'Ping' => 'Démonstration des conventions (à supprimer).',
    ];

    private const REASONS = [
        200 => 'OK',
        201 => 'Créé',
        204 => 'Sans contenu',
        400 => 'Requête invalide',
        401 => 'Non authentifié',
        403 => 'Interdit',
        404 => 'Introuvable',
        409 => 'Conflit',
        413 => 'Corps trop volumineux',
        415 => 'Type de contenu non pris en charge',
        429 => 'Trop de requêtes',
        503 => 'Service indisponible',
    ];

    public function document(OpenApi $openApi): void
    {
        $openApi->setInfo(
            InfoObject::make('Flowlift API')
                ->setVersion('1.0.0')
                ->setDescription(implode("\n\n", [
                    'Back-end de Flowlift. Généré depuis le code Laravel (php artisan scramble:export) : ce fichier décrit l\'API réelle, la CI échoue s\'il ne correspond plus à l\'export.',
                    'Conventions (docs/spec/00-conventions.md) : JSON en camelCase, dates ISO 8601 (réponses en UTC), décimaux en nombres JSON, erreurs RFC 9457 en application/problem+json avec un « code » stable pour les erreurs métier. Paramètres de requête en camelCase, sensibles à la casse ; un tableau se répète sans crochets (tagIds=a&tagIds=b).',
                    'Toute réponse porte l\'en-tête X-Request-Id. Une route inconnue répond 401 sans jeton, 404 avec.',
                ])),
        );
        $openApi->servers = [];
        $openApi->security = [];
        $openApi->tags = array_map(
            fn (string $name, string $description): Tag => new Tag($name, $description),
            array_keys(self::TAGS),
            self::TAGS,
        );

        $components = $openApi->components;
        $components->schemas = [];
        $components->responses = [];
        foreach (Schemas::all() as $name => $schema) {
            $components->addSchema($name, Schema::fromType(new JsonSchema($schema)));
        }
        $components->securitySchemes = [];
        $components->addSecurityScheme(self::BEARER, SecurityScheme::http('bearer')->setDescription(
            'Jeton d\'accès opaque (Sanctum, 15 minutes) renvoyé par /auth/register, /auth/login, /auth/refresh, /auth/google et PUT /me/password.',
        ));
    }

    public function operation(Operation $operation, RouteInfo $routeInfo): void
    {
        $route = $routeInfo->route;
        $attribute = $routeInfo->reflectionMethod()?->getAttributes(ApiOperation::class)[0] ?? null;
        if ($attribute === null) {
            throw new LogicException(sprintf('%s %s : #[ApiOperation] manquant sur %s.', implode('|', $route->methods()), $route->uri(), $route->getActionName()));
        }
        $contract = $attribute->newInstance();

        $middleware = array_map(strval(...), $route->gatherMiddleware());
        $authenticated = in_array('auth:sanctum', $middleware, true);
        $rateLimited = array_filter($middleware, fn (string $name): bool => str_starts_with($name, 'rate.limit:')) !== [];

        $operation->setOperationId($contract->id);
        $operation->setTags([$contract->tag]);
        $operation->summary($contract->summary);
        $operation->description($contract->description);
        $operation->security = $authenticated ? [new SecurityRequirement([self::BEARER => []])] : null;

        $operation->parameters = [...$this->pathParameters($operation, $route->wheres), ...$this->queryParameters($contract->query)];

        $operation->requestBodyObject = null;
        if ($contract->body !== null) {
            $operation->addRequestBodyObject(
                RequestBodyObject::make()
                    ->setContent($contract->bodyType, Schema::fromType(new JsonSchema(Schemas::ref($contract->body))))
                    ->required($contract->bodyRequired),
            );
        }

        $errors = $contract->errors;
        if ($authenticated) {
            $errors[401] = [...($errors[401] ?? []), 'account_not_found'];
        }
        if ($contract->body !== null || $contract->query !== []) {
            $errors[400] ??= [];
        }
        if ($contract->body !== null) {
            $errors[413] ??= [];
            if ($contract->bodyType === ApiOperation::JSON && $contract->bodyRequired) {
                $errors[415] ??= [];
            }
        }
        if ($rateLimited) {
            $errors[429] = ['rate_limited'];
        }

        $responses = [];
        foreach ($contract->responses as $status => $schema) {
            $responses[$status] = $this->success($status, $schema, $contract);
        }
        foreach ($errors as $status => $codes) {
            $responses[$status] = $this->error($status, array_values(array_unique($codes)));
        }
        ksort($responses);
        $operation->responses = array_values($responses);
    }

    /**
     * @param  array<string, string>  $wheres
     * @return list<Parameter>
     */
    private function pathParameters(Operation $operation, array $wheres): array
    {
        $parameters = [];
        foreach ($operation->parameters as $parameter) {
            if (! $parameter instanceof Parameter || $parameter->in !== 'path') {
                continue;
            }

            $isUuid = str_contains($wheres[$parameter->name] ?? '', '[\da-fA-F]{8}');
            $parameters[] = $parameter->setSchema(Schema::fromType(new JsonSchema(
                $isUuid ? ['type' => 'string', 'format' => 'uuid'] : ['type' => 'string'],
            )));
        }

        return $parameters;
    }

    /**
     * @param  array<string, array<string, mixed>>  $query
     * @return list<Parameter>
     */
    private function queryParameters(array $query): array
    {
        $parameters = [];
        foreach ($query as $name => $schema) {
            $required = (bool) ($schema['required'] ?? false);
            $description = is_string($schema['description'] ?? null) ? $schema['description'] : '';
            unset($schema['required'], $schema['description']);

            $parameter = Parameter::make($name, 'query')
                ->required($required)
                ->description($description)
                ->setSchema(Schema::fromType(new JsonSchema($schema)));
            if (($schema['type'] ?? null) === 'array') {
                $parameter->setStyle('form')->setExplode(true);
            }
            $parameters[] = $parameter;
        }

        return $parameters;
    }

    private function success(int $status, ?string $schema, ApiOperation $contract): Response
    {
        $response = Response::make($status)->setDescription(self::REASONS[$status] ?? (string) $status);

        if ($schema === self::FILE) {
            $response->setContent('image/webp', Schema::fromType(new JsonSchema(['type' => 'string', 'contentMediaType' => 'image/webp'])));
        } elseif ($schema === self::TEXT) {
            $response->setContent('text/plain', Schema::fromType(new JsonSchema(['type' => 'string'])));
        } elseif ($schema !== null) {
            $ref = Schemas::ref($schema);
            $response->setContent('application/json', Schema::fromType(new JsonSchema($contract->arrayOf ? ['type' => 'array', 'items' => $ref] : $ref)));
        }

        foreach ($contract->headers[$status] ?? [] as $name => $description) {
            $response->addHeader($name, new Header(description: $description, schema: Schema::fromType(new JsonSchema(['type' => 'string']))));
        }

        return $response;
    }

    /** @param  list<string>  $codes */
    private function error(int $status, array $codes): Response
    {
        $description = self::REASONS[$status] ?? (string) $status;
        $description .= match ($status) {
            400 => ' : validation (« errors » par champ), JSON illisible ou erreur métier (« code »)',
            401 => ' : jeton absent, invalide ou expiré (sans « code »), ou erreur métier',
            413 => ' : corps de plus de 1 Mo (5 Mo + 64 Ko pour un envoi d\'image)',
            415 => ' : corps pas en JSON',
            default => '',
        };
        if ($codes !== []) {
            sort($codes);
            $description .= '. Codes : '.implode(', ', $codes).'.';
        }

        $schema = $codes === []
            ? Schemas::ref('ProblemDetails')
            : ['allOf' => [Schemas::ref('ProblemDetails'), ['properties' => ['code' => ['enum' => $codes]]]]];

        $response = Response::make($status)
            ->setDescription($description)
            ->setContent(self::PROBLEM_JSON, Schema::fromType(new JsonSchema($schema)));

        if ($status === 429) {
            $response->addHeader('Retry-After', new Header(description: 'Secondes avant de réessayer.', schema: Schema::fromType(new JsonSchema(['type' => 'integer']))));
        }

        return $response;
    }
}
