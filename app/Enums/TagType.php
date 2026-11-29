<?php

namespace App\Enums;

/** Catégorie d'un libellé, stockée en texte (tags.type), comme TagType en C#. */
enum TagType: string
{
    case Muscle = 'Muscle';
    case Equipment = 'Equipment';
    case Other = 'Other';
}
