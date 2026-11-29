<?php

namespace App\Exceptions;

use App\Http\Problems\ProblemRenderer;
use RuntimeException;

/**
 * Erreur métier attendue, rendue en ProblemDetails (RFC 9457) par {@see ProblemRenderer}.
 *
 * Le message est renvoyé au client dans « detail » : il ne doit rien contenir de sensible.
 * « code » est un identifiant stable (snake_case) destiné à l'appli ; les extensions sont ajoutées telles
 * quelles au ProblemDetails (ex. la liste des exercices qui bloquent une suppression).
 */
abstract class AppException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $extensions
     */
    public function __construct(
        string $message,
        private readonly ?string $errorCode = null,
        private array $extensions = [],
    ) {
        parent::__construct($message);
    }

    abstract public function status(): int;

    public function errorCode(): ?string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function extensions(): array
    {
        return $this->extensions;
    }

    /**
     * Ajoute une donnée au ProblemDetails : throw (new ConflictException(...))->with('exercises', $list).
     */
    public function with(string $key, mixed $value): static
    {
        $this->extensions[$key] = $value;

        return $this;
    }
}
