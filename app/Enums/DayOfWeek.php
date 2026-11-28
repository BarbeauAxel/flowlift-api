<?php

namespace App\Enums;

/**
 * Jour de la semaine, stocké en texte (workouts.scheduled_day) avec les noms de System.DayOfWeek en C#,
 * dans le même ordre (dimanche d'abord).
 */
enum DayOfWeek: string
{
    case Sunday = 'Sunday';
    case Monday = 'Monday';
    case Tuesday = 'Tuesday';
    case Wednesday = 'Wednesday';
    case Thursday = 'Thursday';
    case Friday = 'Friday';
    case Saturday = 'Saturday';
}
