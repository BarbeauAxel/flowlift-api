<?php

namespace App\Models;

use App\Support\Json;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model as Eloquent;

/**
 * Base de tous les modèles Flowlift.
 * - Les colonnes « timestamp with time zone » sont lues et écrites avec leurs microsecondes et leur décalage.
 * - Toute date est convertie en UTC avant l'écriture, quel que soit son fuseau (AuditInterceptor en C#).
 */
abstract class Model extends Eloquent
{
    protected $dateFormat = 'Y-m-d H:i:s.uP';

    /**
     * @param  mixed  $value
     * @return string|null
     */
    public function fromDateTime($value)
    {
        return empty($value) ? null : $this->asDateTime($value)->utc()->format($this->getDateFormat());
    }

    /** Sérialisation JSON des dates : celle de l'application (Date::serializeUsing, ISO 8601 en UTC). */
    protected function serializeDate(DateTimeInterface $date): string
    {
        return Json::date($date);
    }
}
