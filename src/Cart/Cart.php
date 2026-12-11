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

    /**
     * Empreinte du contenu (produit, quantité, prix unitaire) : change dès qu'une ligne évolue.
     */
    public function fingerprint(): string
    {
        $parts = array_map(
            static fn (CartLine $line): string => \sprintf('%s:%d:%d', $line->product->getId()->toRfc4122(), $line->quantity, $line->unitPriceInCents),
            $this->lines,
        );
        sort($parts);

        return hash('sha256', implode('|', $parts));
    }
}
