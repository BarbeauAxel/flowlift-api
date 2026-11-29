<?php

namespace App\Exceptions;

/** Action interdite à cet utilisateur (403). */
final class ForbiddenException extends AppException
{
    public function status(): int
    {
        return 403;
    }
}
