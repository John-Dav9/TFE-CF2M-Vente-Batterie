<?php

declare(strict_types=1);

namespace App\Cart;

use App\Entity\Product;

/**
 * Ligne du panier : produit courant du catalogue et quantité (montants en centimes).
 */
final readonly class CartLine
{
    public int $lineTotalInCents;

    public function __construct(
        public Product $product,
        public int $quantity,
        public int $maxQuantity,
        public int $unitPriceInCents,
    ) {
        $this->lineTotalInCents = $unitPriceInCents * $quantity;
    }
}
