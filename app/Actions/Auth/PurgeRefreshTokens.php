<?php

namespace App\Actions\Auth;

use App\Models\RefreshToken;
use Illuminate\Support\Facades\Log;

/**
 * Supprime les refresh tokens expirés ou révoqués depuis plus de 7 jours (RefreshTokenPurger en C#). Un token
 * remplacé par rotation reste donc reconnu 7 jours : la détection de vol (token_reused) dure ce délai ; au-delà,
 * le présenter donne invalid_refresh_token.
 * Planifiée chaque nuit à 3 h UTC (bootstrap/app.php, withSchedule), si flowlift.refresh_token_purge.enabled.
 */
final class PurgeRefreshTokens
{
    public const RETENTION_DAYS = 7;

    /** Nombre de tokens supprimés. */
    public function handle(): int
    {
        $limit = (new RefreshToken)->fromDateTime(now()->subDays(self::RETENTION_DAYS));

        $deleted = RefreshToken::query()
            ->where('expires_at', '<', $limit)
            ->orWhere(fn ($query) => $query->whereNotNull('revoked_at')->where('revoked_at', '<', $limit))
            ->delete();
        $count = is_int($deleted) ? $deleted : 0;

        Log::info("Purge des refresh tokens : {$count} supprimé(s)");

        return $count;
    }
}
