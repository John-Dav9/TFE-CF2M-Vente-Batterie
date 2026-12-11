<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Ajustement de stock refusé ; le message, en français, est affichable tel quel.
 */
final class StockAdjustmentException extends \DomainException
{
    public static function wouldBeNegative(string $productName, int $stock, int $delta): self
    {
        return new self(\sprintf('Ajustement refusé pour « %s » : %+d sur un stock de %d rendrait le stock négatif.', $productName, $delta, $stock));
    }

    public static function nullDelta(): self
    {
        return new self('La variation de stock ne peut pas être nulle.');
    }
}
