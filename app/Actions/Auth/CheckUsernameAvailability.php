<?php

namespace App\Actions\Auth;

use App\Auth\AuthErrors;
use App\Models\User;

/**
 * GET /auth/username-available : un pseudo est libre sans tenir compte de la casse (« MAX » est pris si « max »
 * existe), par l'index unique ix_users_username_lower.
 */
final class CheckUsernameAvailability
{
    public function handle(string $username): bool
    {
        return ! User::query()->whereRaw('lower(username) = lower(?)', [$username])->exists();
    }

    public function ensureAvailable(string $username): void
    {
        if (! $this->handle($username)) {
            throw AuthErrors::usernameTaken();
        }
    }
}
