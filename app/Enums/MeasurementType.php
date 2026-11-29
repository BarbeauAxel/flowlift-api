<?php

namespace App\Enums;

/** Type de mesure corporelle, stocké en texte (measurements.type), comme MeasurementType en C#. */
enum MeasurementType: string
{
    case Weight = 'Weight';
    case Height = 'Height';
}
