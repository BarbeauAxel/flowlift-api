<?php

namespace App\Actions\Auth;

use App\Auth\AuthErrors;
use App\Auth\AuthResult;
use App\Auth\AuthTokens;
use App\Exceptions\AppException;
use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * POST /auth/refresh : rotation du refresh token (docs/spec/01-auth.md). Contrôles, dans l'ordre :
 * 1. inconnu → 401 invalid_refresh_token ;
 * 2. révoqué et remplacé par rotation : depuis moins de 30 s → 409 refresh_in_progress (rien n'est révoqué) ;
 *    sinon détection de vol, tous les tokens actifs de l'utilisateur sont révoqués → 401 token_reused ;
 * 3. révoqué sans remplacement → 401 invalid_refresh_token ;
 * 4. expiré → 401 invalid_refresh_token.
 *
 * Concurrence : la ligne du token est verrouillée (SELECT … FOR UPDATE) le temps de la transaction. Deux
 * refresh simultanés du même token ne passent donc jamais tous les deux : le second attend, puis voit le token
 * remplacé (409). La révocation reste conditionnelle (revoked_at encore nul) : si elle ne touche aucune ligne,
 * tout est annulé → 409 refresh_in_progress.
 */
final class RefreshSession
{
    public function __construct(private readonly AuthTokens $tokens) {}

    public function handle(string $refreshToken): AuthResult
    {
        $hash = AuthTokens::hash($refreshToken);

        // L'erreur est renvoyée et non levée dans la transaction : la révocation de la détection de vol doit
        // être validée avant de répondre 401.
        try {
            $result = $this->rotate($hash);
        } catch (RefreshLost) {
            throw AuthErrors::refreshInProgress();
        }

        if ($result instanceof AppException) {
            throw $result;
        }

        return $result;
    }

    private function rotate(string $hash): AuthResult|AppException
    {
        return DB::transaction(function () use ($hash): AuthResult|AppException {
            $token = RefreshToken::query()->where('token_hash', $hash)->lockForUpdate()->first();

            if ($token === null) {
                return AuthErrors::invalidRefreshToken();
            }

            if ($token->revoked_at !== null) {
                if ($token->replaced_by_token_id === null) {
                    return AuthErrors::invalidRefreshToken(); // déconnexion ou révocation globale
                }

                if ($this->tokens->isWithinReuseGrace($token)) {
                    return AuthErrors::refreshInProgress();
                }

                $this->tokens->revokeAllAfterReuse($token->user_id);

                return AuthErrors::tokenReused();
            }

            if ($token->expires_at->lte(now())) {
                return AuthErrors::invalidRefreshToken();
            }

            [$replacement, $value] = $this->tokens->newRefreshToken($token->user_id);
            $replacement->save();

            $revoked = RefreshToken::query()
                ->whereKey($token->id)
                ->whereNull('revoked_at')
                ->update([
                    'revoked_at' => $token->fromDateTime(now()),
                    'replaced_by_token_id' => $replacement->id,
                ]);

            if ($revoked === 0) {
                throw new RefreshLost; // un refresh concurrent a gagné : annulation
            }

            return $this->tokens->respond(User::query()->findOrFail($token->user_id), $value, $replacement->expires_at);
        });
    }
}
