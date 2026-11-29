<?php

namespace App\Services\Storage;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Stockage des fichiers envoyés, sur le disque local « pictures » (LocalFileStorage en C#). Le métier ne connaît
 * que la clé renvoyée par save(), enregistrée en base (pictures.path) ; l'URL publique est calculée à la lecture.
 * Pas de Cloudflare R2 : tout est hébergé sur notre serveur. Non final : les tests simulent des échecs de disque.
 */
class FileStorage
{
    public const DISK = 'pictures';

    /** Enregistre le contenu sous une clé neuve « aaaa/mm/<uuid v7 sans tirets>.<extension> » (mois UTC). */
    public function save(string $content, string $extension = 'webp'): string
    {
        $key = now()->utc()->format('Y/m').'/'.Str::uuid7()->getHex().'.'.$extension;
        $this->disk()->put($this->checked($key), $content);

        return $key;
    }

    /** Supprime le fichier ; sans effet s'il n'existe pas. */
    public function delete(string $key): void
    {
        $this->disk()->delete($this->checked($key));
    }

    /** Supprime le fichier sans jamais échouer : après un commit, un échec est seulement journalisé. */
    public function deleteQuietly(string $key): void
    {
        try {
            $this->delete($key);
        } catch (Throwable $exception) {
            Log::warning("Impossible de supprimer le fichier {$key}", ['exception' => $exception->getMessage()]);
        }
    }

    public function exists(string $key): bool
    {
        return $this->disk()->exists($this->checked($key));
    }

    /** Chemin absolu du fichier sur le disque (lecture par FileController, tests). */
    public function path(string $key): string
    {
        return $this->disk()->path($this->checked($key));
    }

    /** URL publique : préfixe (flowlift.storage.public_base_url, « /files ») + « / » + clé. */
    public function publicUrl(string $key): string
    {
        return rtrim(config()->string('flowlift.storage.public_base_url'), '/').'/'.$key;
    }

    /**
     * Refuse toute clé qui sortirait du dossier de stockage : chemin absolu, « .. » remontant au-dessus de la
     * racine, antislash, octet nul. Les clés produites par save() sont toujours acceptées.
     */
    public function checked(string $key): string
    {
        if ($key === '' || str_contains($key, "\0") || str_contains($key, '\\') || str_starts_with($key, '/') || preg_match('/^[A-Za-z]:/', $key) === 1) {
            throw new InvalidArgumentException("Chemin de fichier hors du stockage : {$key}");
        }

        $depth = 0;
        foreach (explode('/', $key) as $segment) {
            $depth += match ($segment) {
                '', '.' => 0,
                '..' => -1,
                default => 1,
            };
            if ($depth < 0) {
                throw new InvalidArgumentException("Chemin de fichier hors du stockage : {$key}");
            }
        }

        if ($depth === 0) {
            throw new InvalidArgumentException("Chemin de fichier hors du stockage : {$key}");
        }

        return $key;
    }

    private function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }
}
