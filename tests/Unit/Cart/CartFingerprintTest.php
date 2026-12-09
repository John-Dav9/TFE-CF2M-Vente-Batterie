<?php

declare(strict_types=1);

namespace App\Tests\Unit\Cart;

use App\Cart\Cart;
use App\Cart\CartLine;
use App\Entity\Category;
use App\Entity\Product;
use PHPUnit\Framework\TestCase;

final class CartFingerprintTest extends TestCase
{
    private function produit(int $prix = 1000): Product
    {
        $categorie = (new Category('Rides'))->setParent(new Category('Cymbales'));

        return (new Product('Produit', $categorie, $prix))->initializeStock(50);
    }

    public function testEmpreinteStableEtIndependanteDeLOrdreDesLignes(): void
    {
        $a = $this->produit();
        $b = $this->produit();

        $panier1 = new Cart([new CartLine($a, 2, 50, 1000), new CartLine($b, 1, 50, 500)]);
        $panier2 = new Cart([new CartLine($b, 1, 50, 500), new CartLine($a, 2, 50, 1000)]);

        self::assertSame($panier1->fingerprint(), $panier2->fingerprint(), 'L\'ordre des lignes ne doit pas changer l\'empreinte.');
        self::assertSame($panier1->fingerprint(), $panier1->fingerprint());
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $panier1->fingerprint());
    }

    public function testEmpreinteChangeQuandLaQuantiteChange(): void
    {
        $a = $this->produit();

        self::assertNotSame(
            (new Cart([new CartLine($a, 2, 50, 1000)]))->fingerprint(),
            (new Cart([new CartLine($a, 3, 50, 1000)]))->fingerprint(),
        );
    }

    public function testEmpreinteChangeQuandLePrixChange(): void
    {
        $a = $this->produit();

        self::assertNotSame(
            (new Cart([new CartLine($a, 2, 50, 1000)]))->fingerprint(),
            (new Cart([new CartLine($a, 2, 50, 1001)]))->fingerprint(),
            'Un centime d\'écart doit changer l\'empreinte.',
        );
    }

    public function testEmpreinteChangeQuandLeProduitChange(): void
    {
        self::assertNotSame(
            (new Cart([new CartLine($this->produit(), 1, 50, 1000)]))->fingerprint(),
            (new Cart([new CartLine($this->produit(), 1, 50, 1000)]))->fingerprint(),
        );
    }

    public function testEmpreintePanierVideDefinie(): void
    {
        self::assertSame((new Cart())->fingerprint(), (new Cart())->fingerprint());
        self::assertNotSame((new Cart())->fingerprint(), (new Cart([new CartLine($this->produit(), 1, 50, 1000)]))->fingerprint());
    }
}
