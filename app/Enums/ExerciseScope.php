<?php

namespace App\Enums;

/** Filtre « scope » de GET /exercises (ExerciseScope en C#), lu sans tenir compte de la casse. */
enum ExerciseScope: string
{
    /** Tout ce que je peux voir. */
    case All = 'all';

    /** Ceux que j'ai créés. */
    case Mine = 'mine';

    /** Le catalogue officiel. */
    case Global = 'global';

    /** Les exercices publics de la communauté (hors catalogue officiel). */
    case Public = 'public';
}
