<?php

namespace App\Support;

/**
 * Texte reçu d'un client.
 */
final class Text
{
    /** Retire les blancs Unicode du début et de la fin, comme string.Trim() en C# (trim() ne voit que l'ASCII). */
    public static function trim(string $value): string
    {
        return (string) preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $value);
    }
}
