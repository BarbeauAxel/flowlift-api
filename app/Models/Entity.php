<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;

/**
 * Entité à identifiant UUID v7 et horodatages created_at / updated_at, comme Entity en C# :
 * - l'identifiant est généré dès la construction (côté application) ; un identifiant fourni est conservé ;
 * - created_at et updated_at viennent toujours de l'horloge de l'application : à la création, les deux ;
 *   à la modification, updated_at seul, et une tentative de modifier created_at est ignorée.
 */
abstract class Entity extends Model
{
    use HasUuids;

    /** @param  array<string, mixed>  $attributes */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        if (! isset($this->attributes[$this->getKeyName()])) {
            $this->setAttribute($this->getKeyName(), $this->newUniqueId());
        }
    }

    /** Horodatages imposés par l'horloge, comme AuditInterceptor en C#. */
    public function updateTimestamps(): static
    {
        $now = $this->freshTimestamp();

        $this->setUpdatedAt($now);

        if (! $this->exists) {
            $this->setCreatedAt($now);
        } elseif ($this->isDirty(static::CREATED_AT)) {
            $this->attributes[static::CREATED_AT] = $this->original[static::CREATED_AT];
        }

        return $this;
    }
}
