<?php

namespace App\Enums;

/** Tri « sort » de GET /exercises (ExerciseSort en C#), lu sans tenir compte de la casse. */
enum ExerciseSort: string
{
    /** Likes décroissants, puis libellé, puis Id. */
    case Popular = 'popular';

    /** Libellé, puis Id. */
    case Alpha = 'alpha';

    /** Plus récents d'abord (createdAt puis Id décroissants). */
    case Recent = 'recent';
}
