<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Clé primaire composée (likes, valeurs de série) : Eloquent n'en gère qu'une colonne, ce trait cible les
 * lignes par toutes les colonnes de la clé pour les mises à jour, suppressions et rechargements.
 * Le modèle déclare ses colonnes dans compositeKey() ; $primaryKey reste la première (exigée par Eloquent).
 */
trait HasCompositeKey
{
    /** @return list<string> */
    abstract public function compositeKey(): array;

    public function getIncrementing(): bool
    {
        return false;
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSaveQuery($query)
    {
        foreach ($this->compositeKey() as $column) {
            $query->where($column, '=', $this->original[$column] ?? $this->getAttribute($column));
        }

        return $query;
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSelectQuery($query)
    {
        return $this->setKeysForSaveQuery($query);
    }
}
