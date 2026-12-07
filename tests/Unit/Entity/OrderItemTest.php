<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class OrderItemTest extends TestCase
{
    private function creerProduit(): Product
    {
        $categorie = (new Category('Rides'))->setParent(new Category('Cymbales'));

        return (new Product('Ride Zildjian 20"', $categorie, 45099))
            ->setImageFilename('ride.webp')
            ->initializeStock(10);
    }

    private function creerCommande(): Order
    {
        return new Order(new User('client@example.com', 'Jeanne', 'Dupont'));
    }

    public function testSnapshotCopieNomImageEtPrix(): void
    {
        $ligne = new OrderItem($this->creerCommande(), $this->creerProduit(), 2);

        self::assertSame('Ride Zildjian 20"', $ligne->getProductName());
        self::assertSame('ride.webp', $ligne->getProductImage());
        self::assertSame(45099, $ligne->getUnitPriceInCents());
        self::assertSame(2, $ligne->getQuantity());
    }

    public function testModifierLeProduitNeChangePasLaLigne(): void
    {
        $produit = $this->creerProduit();
        $ligne = new OrderItem($this->creerCommande(), $produit, 1);

        $produit->setName('Nouveau nom')->setPriceInCents(1)->setImageFilename('autre.webp');

        self::assertSame('Ride Zildjian 20"', $ligne->getProductName(), 'Le nom doit rester figé.');
        self::assertSame('ride.webp', $ligne->getProductImage(), 'L\'image doit rester figée.');
        self::assertSame(45099, $ligne->getUnitPriceInCents(), 'Le prix doit rester figé.');
    }

    public function testTotalDeLigne(): void
    {
        $ligne = new OrderItem($this->creerCommande(), $this->creerProduit(), 3);

        self::assertSame(135297, $ligne->getLineTotalInCents());
    }

    public function testQuantiteInferieureAUnRefusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new OrderItem($this->creerCommande(), $this->creerProduit(), 0);
    }
}
