<?php

namespace App\Actions\Auth;

use App\Auth\AuthTokens;
use App\Models\PersonalAccessToken;
use App\Models\RefreshToken;
use Illuminate\Support\Facades\DB;

/**
 * POST /auth/logout : toujours silencieux pour le client (204), même pour un token inconnu.
 * - token actif : révoqué ;
 * - déjà remplacé depuis moins de 30 s : son remplaçant est révoqué (déconnexion pendant un refresh concurrent) ;
 * - déjà remplacé depuis plus longtemps : signal de vol, tous les tokens actifs de l'utilisateur sont révoqués ;
 * - révoqué sans remplacement : rien.
 * En plus de la version C# (un JWT ne se révoque pas) : le jeton d'accès de la requête, s'il est valide, est
 * supprimé.
 */
final class LogoutSession
{
    public function __construct(private readonly AuthTokens $tokens) {}

    public function handle(string $refreshToken, ?PersonalAccessToken $accessToken): void
    {
        DB::transaction(function () use ($refreshToken, $accessToken): void {
            $accessToken?->delete();

            $token = RefreshToken::query()->where('token_hash', AuthTokens::hash($refreshToken))->lockForUpdate()->first();
            if ($token === null) {
                return;
            }

            if ($token->revoked_at === null) {
                $this->tokens->revoke($token->id);
            } elseif ($token->replaced_by_token_id !== null) {
                if ($this->tokens->isWithinReuseGrace($token)) {
                    $this->tokens->revoke($token->replaced_by_token_id);
                } else {
                    $this->tokens->revokeAllAfterReuse($token->user_id);
                }
            }
        });
    }
}
