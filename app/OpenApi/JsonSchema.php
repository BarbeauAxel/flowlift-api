<?php

namespace App\OpenApi;

use Dedoc\Scramble\Support\Generator\Types\Type;

/**
 * Schéma JSON écrit tel quel dans le document OpenAPI (Scramble ne sait pas inférer les projections SQL de l'API :
 * les formes exactes sont déclarées dans App\OpenApi\Schemas).
 */
final class JsonSchema extends Type
{
    /** @param  array<string, mixed>  $schema */
    public function __construct(private readonly array $schema)
    {
        parent::__construct('');
    }

    /** @return array<string, mixed> */
    public function serializeAs31(): array
    {
        return $this->schema;
    }

    /** @return array<string, mixed> */
    public function serializeAs32(): array
    {
        return $this->schema;
    }
}
