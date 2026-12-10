<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Variation relative de stock saisie dans le back-office (DTO mutable de formulaire).
 */
final class StockAdjustmentData
{
    #[Assert\NotNull(message: 'Saisissez une variation (ex. 5 ou -2).')]
    #[Assert\NotEqualTo(value: 0, message: 'La variation ne peut pas être nulle.')]
    #[Assert\Range(min: -1_000_000, max: 1_000_000)]
    public ?int $delta = null;
}
