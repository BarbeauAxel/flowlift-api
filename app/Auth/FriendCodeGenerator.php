<?php

namespace App\Auth;

use App\Models\User;

/**
 * Code ami : 10 caractères tirés d'un alphabet sans caractères ambigus (ni 0/O, ni 1/I/L), aléatoire
 * cryptographique (random_int). Lié dans le container : un test peut imposer des collisions.
 */
class FriendCodeGenerator
{
    public const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function generate(): string
    {
        $code = '';
        for ($i = 0; $i < User::FRIEND_CODE_LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }
}
