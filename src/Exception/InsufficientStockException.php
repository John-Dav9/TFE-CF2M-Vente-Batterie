<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Levée lorsqu'on tente de décrémenter un stock au-delà de la quantité disponible.
 */
final class InsufficientStockException extends \DomainException
{
}
