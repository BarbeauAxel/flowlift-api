<?php

namespace App\Exceptions;

/** Conflit avec l'état actuel (409). */
final class ConflictException extends AppException
{
    public function status(): int
    {
        return 409;
    }
}
