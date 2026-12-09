<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Transition de commande refusée par le workflow ; le message, en français, est affichable tel quel.
 */
final class OrderTransitionException extends \DomainException
{
    public static function cannotCancel(string $reference): self
    {
        return new self(sprintf('La commande %s ne peut plus être annulée.', $reference));
    }
}
