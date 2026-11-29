<?php

namespace App\Enums;

/** Filtre « scope » de GET /workouts (WorkoutScope en C#), lu sans tenir compte de la casse. Pas de « all ». */
enum WorkoutScope: string
{
    /** Mes programmes (défaut). */
    case Mine = 'mine';

    /** Les programmes officiels. */
    case Global = 'global';

    /** Les programmes publics de la communauté (hors officiels). */
    case Public = 'public';
}
