<?php

namespace App\Enums;

/** Type de série, stocké en texte (sets.type, « Normal » par défaut), comme SetType en C#. */
enum SetType: string
{
    case Normal = 'Normal';
    case Warmup = 'Warmup';
    case Drop = 'Drop';
    case Failure = 'Failure';
}
