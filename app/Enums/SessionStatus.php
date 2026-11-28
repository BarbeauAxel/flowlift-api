<?php

namespace App\Enums;

/** Filtre « status » de GET /sessions (SessionStatus en C#), lu sans tenir compte de la casse. */
enum SessionStatus: string
{
    /** Terminées (défaut). */
    case Ended = 'ended';

    /** En cours (endedAt null). */
    case InProgress = 'inProgress';

    case All = 'all';
}
