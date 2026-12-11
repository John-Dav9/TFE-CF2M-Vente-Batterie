<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\ShippingCountry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ShippingCountryTest extends TestCase
{
    public function testLaListeDesPaysLivresEstFermee(): void
    {
        self::assertSame(['BE', 'FR', 'NL', 'ES'], array_map(static fn (ShippingCountry $p): string => $p->value, ShippingCountry::cases()));
    }

    public function testLibellesFrancais(): void
    {
        self::assertSame('Belgique', ShippingCountry::Belgium->label());
        self::assertSame('France', ShippingCountry::France->label());
        self::assertSame('Pays-Bas', ShippingCountry::Netherlands->label());
        self::assertSame('Espagne', ShippingCountry::Spain->label());
    }

    public function testUnPaysHorsListeEstRefuse(): void
    {
        self::assertNull(ShippingCountry::tryFrom('DE'), 'L\'Allemagne n\'est pas livrée.');
        self::assertNull(ShippingCountry::tryFrom('fr'), 'Le code doit être en majuscules.');
    }

    /**
     * @return iterable<string, array{ShippingCountry, string, bool}>
     */
    public static function codesPostaux(): iterable
    {
        yield 'BE valide' => [ShippingCountry::Belgium, '1000', true];
        yield 'BE trop long' => [ShippingCountry::Belgium, '10000', false];
        yield 'BE lettres' => [ShippingCountry::Belgium, '10A0', false];
        yield 'FR valide' => [ShippingCountry::France, '75001', true];
        yield 'FR trop court' => [ShippingCountry::France, '7500', false];
        yield 'ES valide' => [ShippingCountry::Spain, '28001', true];
        yield 'ES trop long' => [ShippingCountry::Spain, '280010', false];
        yield 'NL valide avec espace' => [ShippingCountry::Netherlands, '1011 AB', true];
        yield 'NL valide sans espace' => [ShippingCountry::Netherlands, '1011ab', true];
        yield 'NL sans lettres' => [ShippingCountry::Netherlands, '1011', false];
        yield 'NL trois lettres' => [ShippingCountry::Netherlands, '1011 ABC', false];
    }

    #[DataProvider('codesPostaux')]
    public function testMotifDeCodePostal(ShippingCountry $pays, string $code, bool $attendu): void
    {
        self::assertSame($attendu, 1 === preg_match($pays->postalCodePattern(), $code), \sprintf('Code postal « %s » pour %s.', $code, $pays->value));
    }
}
