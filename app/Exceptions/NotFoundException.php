<?php

namespace App\Exceptions;

/** Ressource introuvable ou invisible pour cet utilisateur (404). */
final class NotFoundException extends AppException
{
    public function status(): int
    {
        return 404;
    }
}
