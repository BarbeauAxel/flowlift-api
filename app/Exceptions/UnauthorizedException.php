<?php

namespace App\Exceptions;

/** Authentification refusée (401). */
final class UnauthorizedException extends AppException
{
    public function status(): int
    {
        return 401;
    }
}
