<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Pays vers lesquels la boutique livre (code ISO 3166-1 alpha-2).
 */
enum ShippingCountry: string
{
    case Belgium = 'BE';
    case France = 'FR';
    case Netherlands = 'NL';
    case Spain = 'ES';

    /**
     * Libellé français affiché à l'utilisateur.
     */
    public function label(): string
    {
        return match ($this) {
            self::Belgium => 'Belgique',
            self::France => 'France',
            self::Netherlands => 'Pays-Bas',
            self::Spain => 'Espagne',
        };
    }

    /**
     * Expression régulière (avec délimiteurs) du code postal attendu dans ce pays.
     */
    public function postalCodePattern(): string
    {
        return match ($this) {
            self::Belgium => '/^\d{4}$/',
            self::France, self::Spain => '/^\d{5}$/',
            self::Netherlands => '/^\d{4} ?[A-Za-z]{2}$/',
        };
    }
}
