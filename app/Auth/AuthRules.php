<?php

namespace App\Auth;

use App\Models\User;
use Closure;

/**
 * Règles de saisie communes à l'authentification (AuthRules en C#, docs/spec/01-auth.md).
 * Les valeurs reçues ne sont jamais modifiées implicitement (pas de TrimStrings) : l'e-mail est normalisé
 * explicitement par normalizeEmail(), le mot de passe n'est jamais modifié.
 */
final class AuthRules
{
    public const USERNAME_MIN_LENGTH = 3;

    public const PASSWORD_MIN_LENGTH = 8;

    /** Borne haute : évite de hacher des mots de passe de plusieurs Mo. */
    public const PASSWORD_MAX_LENGTH = 128;

    /**
     * 3 à 32 caractères ASCII : lettres, chiffres, « . » et « _ », sans « . » ni « _ » au début ou à la fin.
     * « D » : « $ » ne tolère pas de saut de ligne final.
     */
    public const USERNAME_PATTERN = '/^(?=.{3,32}$)[A-Za-z0-9](?:[A-Za-z0-9._]*[A-Za-z0-9])?$/D';

    public const USERNAME_MESSAGE = 'Le pseudo ne peut contenir que des lettres, des chiffres, « . » et « _ », sans « . » ni « _ » au début ou à la fin.';

    public const PASSWORD_MESSAGE = 'Le mot de passe doit contenir au moins une lettre et un chiffre.';

    /** E-mail normalisé : trim puis minuscules (comme le mutateur de User::$email). */
    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /** @return list<mixed> */
    public static function username(): array
    {
        return ['string', 'between:'.self::USERNAME_MIN_LENGTH.','.User::USERNAME_MAX_LENGTH, 'regex:'.self::USERNAME_PATTERN];
    }

    /**
     * 8 à 128 caractères, au moins une lettre et un chiffre (au sens Unicode).
     *
     * @return list<mixed>
     */
    public static function password(): array
    {
        return [
            'string',
            'between:'.self::PASSWORD_MIN_LENGTH.','.self::PASSWORD_MAX_LENGTH,
            function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && (preg_match('/\p{L}/u', $value) !== 1 || preg_match('/\p{Nd}/u', $value) !== 1)) {
                    $fail(self::PASSWORD_MESSAGE);
                }
            },
        ];
    }

    /**
     * Adresse e-mail valide au sens de la version C# (EmailAddress() de FluentValidation) : un seul « @ », ni au
     * début ni à la fin. La validité réelle se prouve par l'usage, pas par une expression régulière.
     *
     * @return list<mixed>
     */
    public static function email(): array
    {
        return [
            'string',
            'max:'.User::EMAIL_MAX_LENGTH,
            function (string $attribute, mixed $value, Closure $fail): void {
                $at = is_string($value) ? strpos($value, '@') : false;
                if (! is_string($value) || $at === false || $at === 0 || $at === strlen($value) - 1 || $at !== strrpos($value, '@')) {
                    $fail('Le champ :attribute doit être une adresse e-mail valide.');
                }
            },
        ];
    }

    /**
     * Messages personnalisés des règles ci-dessus, pour un champ donné.
     *
     * @return array<string, string>
     */
    public static function messages(string $usernameField = 'username'): array
    {
        return [$usernameField.'.regex' => self::USERNAME_MESSAGE];
    }
}
