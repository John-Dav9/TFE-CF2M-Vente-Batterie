<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Twig\PriceExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriceExtensionTest extends TestCase
{
    /**
     * Normalise les espaces insécables (NBSP, NNBSP) en espaces simples pour comparer de façon robuste.
     */
    private function normaliser(string $texte): string
    {
        return str_replace(["\u{00A0}", "\u{202F}"], ' ', $texte);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function montants(): iterable
    {
        yield 'zéro' => [0, '0,00 €'];
        yield 'un centime' => [1, '0,01 €'];
        yield 'dix centimes' => [10, '0,10 €'];
        yield 'prix courant' => [1999, '19,99 €'];
        yield 'séparateur de milliers' => [100000, '1 000,00 €'];
        yield 'grand montant' => [123456789, '1 234 567,89 €'];
    }

    #[DataProvider('montants')]
    public function testFormatteUnMontantEnCentimes(int $centimes, string $attendu): void
    {
        $resultat = (new PriceExtension())->formatPrice($centimes);

        self::assertSame($attendu, $this->normaliser($resultat), \sprintf('%d centimes doivent s\'afficher « %s ».', $centimes, $attendu));
    }

    public function testLeSeparateurDeMillierEstUnEspaceInsecable(): void
    {
        $resultat = (new PriceExtension())->formatPrice(100000);

        self::assertDoesNotMatchRegularExpression('/ /', $resultat, 'Aucun espace simple : un espace insécable évite le retour à la ligne dans le prix.');
    }
}
