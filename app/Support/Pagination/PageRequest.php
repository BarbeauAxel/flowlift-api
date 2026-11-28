<?php

namespace App\Support\Pagination;

use InvalidArgumentException;

/**
 * Pagination lue dans la query string (?page=&pageSize=) : page ≥ 1 (défaut 1), pageSize de 1 à 100 (défaut 20).
 * Les bornes sont validées par la Form Request (rules()), avec un 400 hors bornes.
 */
final readonly class PageRequest
{
    public const DEFAULT_PAGE_SIZE = 20;

    public const MAX_PAGE_SIZE = 100;

    public function __construct(public int $page = 1, public int $pageSize = self::DEFAULT_PAGE_SIZE)
    {
        if ($page < 1 || $pageSize < 1 || $pageSize > self::MAX_PAGE_SIZE) {
            throw new InvalidArgumentException(
                "Pagination hors bornes (page {$page}, pageSize {$pageSize}) : la requête n'a pas été validée.",
            );
        }
    }

    /**
     * Règles à fusionner dans celles d'une Form Request paginée.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'pageSize' => ['sometimes', 'integer', 'between:1,'.self::MAX_PAGE_SIZE],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromValidated(array $validated): self
    {
        $page = $validated['page'] ?? 1;
        $pageSize = $validated['pageSize'] ?? self::DEFAULT_PAGE_SIZE;

        return new self(is_numeric($page) ? (int) $page : 1, is_numeric($pageSize) ? (int) $pageSize : self::DEFAULT_PAGE_SIZE);
    }
}
