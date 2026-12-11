<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

/**
 * Filtre Twig « price » : convertit un montant en centimes (int) en prix lisible, ex. 1999 -> « 19,99 € ».
 */
final class PriceExtension
{
    #[AsTwigFilter('price')]
    public function formatPrice(int $cents, string $currency = 'EUR'): string
    {
        $formatter = new \NumberFormatter('fr_FR', \NumberFormatter::CURRENCY);
        // Division uniquement pour l'affichage : le stockage reste en centimes entiers.
        $formatted = $formatter->formatCurrency($cents / 100, $currency);

        return false === $formatted ? \sprintf('%d,%02d €', intdiv($cents, 100), $cents % 100) : $formatted;
    }
}
