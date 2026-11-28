<?php

namespace App\Auth;

use App\Exceptions\BadRequestException;
use App\Exceptions\ConflictException;
use App\Exceptions\UnauthorizedException;

/**
 * Erreurs de l'authentification : codes stables (AuthErrorCodes en C#) et messages identiques à la version C#.
 */
final class AuthErrors
{
    public const EMAIL_TAKEN = 'email_taken';

    public const USERNAME_TAKEN = 'username_taken';

    public const USERNAME_REQUIRED = 'username_required';

    public const INVALID_CREDENTIALS = 'invalid_credentials';

    public const INVALID_REFRESH_TOKEN = 'invalid_refresh_token';

    public const TOKEN_REUSED = 'token_reused';

    public const REFRESH_IN_PROGRESS = 'refresh_in_progress';

    public const INVALID_GOOGLE_TOKEN = 'invalid_google_token';

    public static function emailTaken(): ConflictException
    {
        return new ConflictException('Un compte existe déjà avec cet e-mail.', self::EMAIL_TAKEN);
    }

    public static function usernameTaken(): ConflictException
    {
        return new ConflictException('Ce pseudo est déjà pris.', self::USERNAME_TAKEN);
    }

    public static function usernameRequired(): BadRequestException
    {
        return new BadRequestException("Choisissez un pseudo pour terminer l'inscription.", self::USERNAME_REQUIRED);
    }

    public static function invalidCredentials(): UnauthorizedException
    {
        return new UnauthorizedException('E-mail ou mot de passe incorrect.', self::INVALID_CREDENTIALS);
    }

    public static function invalidRefreshToken(): UnauthorizedException
    {
        return new UnauthorizedException('Session expirée : reconnectez-vous.', self::INVALID_REFRESH_TOKEN);
    }

    public static function refreshInProgress(): ConflictException
    {
        return new ConflictException('Session en cours de renouvellement : réessayez avec le nouveau refresh token.', self::REFRESH_IN_PROGRESS);
    }

    public static function tokenReused(): UnauthorizedException
    {
        return new UnauthorizedException('Session révoquée par sécurité : reconnectez-vous.', self::TOKEN_REUSED);
    }

    public static function invalidGoogleToken(): UnauthorizedException
    {
        return new UnauthorizedException('Connexion Google impossible : jeton invalide ou expiré.', self::INVALID_GOOGLE_TOKEN);
    }
}
