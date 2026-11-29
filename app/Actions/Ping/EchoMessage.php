<?php

namespace App\Actions\Ping;

use Carbon\CarbonImmutable;

/**
 * Exemple d'Action (fonctionnalité de démonstration, à supprimer) : renvoie le message reçu et l'heure de
 * réception. L'heure vient toujours de now() (figée dans les tests).
 */
final class EchoMessage
{
    /**
     * @return array{message: string, repeat: int, receivedAt: CarbonImmutable}
     */
    public function handle(string $message, int $repeat): array
    {
        return ['message' => $message, 'repeat' => $repeat, 'receivedAt' => now()->toImmutable()];
    }
}
