<?php

namespace App\Exceptions;

/** Requête refusée (400) : règle métier non respectée. */
final class BadRequestException extends AppException
{
    public function status(): int
    {
        return 400;
    }
}
