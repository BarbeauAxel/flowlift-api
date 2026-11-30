<?php

namespace App\OpenApi;

use Attribute;

/**
 * Contrat d'une route (docs/openapi.json), à poser sur la méthode du contrôleur. Scramble fournit le chemin et les
 * paramètres de chemin ; tout le reste vient d'ici, et ContractTransformer refuse d'exporter une route sans cet
 * attribut.
 *
 * Ajoutés automatiquement par ContractTransformer, selon la route :
 * - auth:sanctum → sécurité Bearer et 401 (code account_not_found possible) ;
 * - corps JSON → 400 (validation, JSON illisible ou pas un objet), 413 (corps de plus de 1 Mo) et 415 (corps pas en
 *   JSON) ;
 * - paramètres de requête → 400 (validation) ;
 * - rate.limit → 429 rate_limited.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class ApiOperation
{
    public const JSON = 'application/json';

    public const MULTIPART = 'multipart/form-data';

    /**
     * @param  array<int, string|null>  $responses  succès : statut → schéma (components/schemas), null sans corps
     * @param  array<int, list<string>>  $errors  erreurs propres à la route : statut → codes métier possibles
     * @param  array<string, array<string, mixed>>  $query  paramètres de requête : nom → schéma JSON, avec en plus
     *                                                      « required » (bool) et « description »
     * @param  bool  $arrayOf  la réponse de succès est un tableau du schéma
     * @param  array<int, array<string, string>>  $headers  en-têtes de réponse : statut → nom → description
     */
    public function __construct(
        public string $id,
        public string $tag,
        public string $summary,
        public array $responses,
        public array $errors = [],
        public ?string $body = null,
        public string $bodyType = self::JSON,
        public bool $bodyRequired = true,
        public array $query = [],
        public bool $arrayOf = false,
        public array $headers = [],
        public string $description = '',
    ) {}
}
