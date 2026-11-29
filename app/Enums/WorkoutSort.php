<?php

namespace App\Enums;

/** Tri « sort » de GET /workouts (WorkoutSort en C#), lu sans tenir compte de la casse. */
enum WorkoutSort: string
{
    /** Plus récents d'abord (défaut) : createdAt puis Id décroissants. */
    case Recent = 'recent';

    /** Likes décroissants, puis nom, puis Id. */
    case Popular = 'popular';

    /** Nom, puis Id. */
    case Alpha = 'alpha';
}
