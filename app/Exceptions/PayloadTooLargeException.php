<?php

namespace App\Exceptions;

/** Contenu trop volumineux (413). */
final class PayloadTooLargeException extends AppException
{
    public function status(): int
    {
        return 413;
    }
}
