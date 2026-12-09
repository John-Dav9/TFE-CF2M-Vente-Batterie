<?php

declare(strict_types=1);

namespace App\Cart;

/**
 * Panier rapproché du catalogue : lignes valides et corrections appliquées (notices).
 */
final readonly class Cart
{
    /**
     * @param list<CartLine> $lines
     * @param list<string>   $notices
     */
    public function __construct(
        public array $lines = [],
        public array $notices = [],
    ) {
    }

    public function getTotalQuantity(): int
    {
        return array_sum(array_map(static fn (CartLine $line): int => $line->quantity, $this->lines));
    }

    public function getSubtotalInCents(): int
    {
        return array_sum(array_map(static fn (CartLine $line): int => $line->lineTotalInCents, $this->lines));
    }

    public function isEmpty(): bool
    {
        return [] === $this->lines;
    }
}
