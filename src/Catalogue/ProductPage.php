<?php

declare(strict_types=1);

namespace App\Catalogue;

use App\Entity\Product;

/**
 * Page de résultats du catalogue (produits de la page courante + informations de pagination).
 */
final readonly class ProductPage
{
    /**
     * @param list<Product> $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $perPage,
    ) {
    }

    public function pagesCount(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->pagesCount();
    }
}
