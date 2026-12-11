<?php

declare(strict_types=1);

namespace App\Tests\Unit\Cart;

use App\Cart\Cart;
use App\Cart\CartLine;
use App\Entity\Category;
use App\Entity\Product;
use PHPUnit\Framework\TestCase;

final class CartTest extends TestCase
{
    private function produit(int $prix, int $stock = 10): Product
    {
        $categorie = (new Category('Rides'))->setParent(new Category('Cymbales'));

        return (new Product('Produit', $categorie, $prix))->initializeStock($stock);
    }

    public function testLignePrixFoisQuantiteEnCentimes(): void
    {
        $ligne = new CartLine($this->produit(1999), 3, 10, 1999);

        self::assertSame(5997, $ligne->lineTotalInCents, 'Le total de ligne doit être un entier exact en centimes.');
        self::assertIsInt($ligne->lineTotalInCents);
    }

    public function testPanierVide(): void
    {
        $panier = new Cart();

        self::assertTrue($panier->isEmpty(), 'Un panier sans ligne est vide.');
        self::assertSame(0, $panier->getSubtotalInCents());
        self::assertSame(0, $panier->getTotalQuantity());
        self::assertSame([], $panier->notices);
    }

    public function testSousTotalEtQuantiteTotale(): void
    {
        $panier = new Cart([
            new CartLine($this->produit(1999), 3, 10, 1999),
            new CartLine($this->produit(1), 2, 10, 1),
            new CartLine($this->produit(33333), 1, 10, 33333),
        ], ['Notice']);

        self::assertFalse($panier->isEmpty());
        self::assertSame(5997 + 2 + 33333, $panier->getSubtotalInCents(), 'Le sous-total est la somme des totaux de ligne.');
        self::assertIsInt($panier->getSubtotalInCents());
        self::assertSame(6, $panier->getTotalQuantity(), 'La quantité totale est la somme des quantités.');
        self::assertSame(['Notice'], $panier->notices);
    }

    public function testAucuneErreurDArrondiSurPetitsMontants(): void
    {
        // 0,10 € x 3 + 0,20 € x 1 = 0,50 € : piège classique des flottants (0.1 + 0.2).
        $panier = new Cart([
            new CartLine($this->produit(10), 3, 10, 10),
            new CartLine($this->produit(20), 1, 10, 20),
        ]);

        self::assertSame(50, $panier->getSubtotalInCents());
    }

    public function testSousTotalMaximalPossibleResteUnEntierExact(): void
    {
        // Pire cas autorisé : 30 lignes x 10 unités x prix plafond de 1 000 000 centimes.
        $lignes = [];
        for ($i = 0; $i < 30; ++$i) {
            $lignes[] = new CartLine($this->produit(1_000_000), 10, 10, 1_000_000);
        }
        $panier = new Cart($lignes);

        self::assertSame(300_000_000, $panier->getSubtotalInCents(), 'Le sous-total maximal doit rester exact.');
        self::assertIsInt($panier->getSubtotalInCents(), 'Le sous-total ne doit jamais devenir un float.');
        self::assertSame(300, $panier->getTotalQuantity());
    }
}
