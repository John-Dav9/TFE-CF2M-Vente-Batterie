<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use App\Entity\Product;
use App\Exception\InsufficientStockException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Uid\UuidV7;

final class ProductTest extends TestCase
{
    private function creerProduit(int $stock = 5): Product
    {
        $categorie = (new Category('Rides'))->setParent(new Category('Cymbales'));

        return (new Product('Ride Zildjian 20"', $categorie, 45000))->initializeStock($stock);
    }

    public function testUuidV7PresentDesLeConstructeur(): void
    {
        self::assertInstanceOf(UuidV7::class, $this->creerProduit()->getId(), 'L\'identifiant doit être un UUID v7.');
    }

    public function testDecreaseStockNominal(): void
    {
        $produit = $this->creerProduit(5);
        $produit->decreaseStock(3);

        self::assertSame(2, $produit->getStock());
    }

    public function testDecreaseStockJusquAZeroEstAutorise(): void
    {
        $produit = $this->creerProduit(5);
        $produit->decreaseStock(5);

        self::assertSame(0, $produit->getStock());
    }

    public function testDecreaseStockInsuffisantLeveUneException(): void
    {
        $produit = $this->creerProduit(2);

        try {
            $produit->decreaseStock(3);
            self::fail('Une InsufficientStockException était attendue.');
        } catch (InsufficientStockException) {
            self::assertSame(2, $produit->getStock(), 'Le stock ne doit pas changer en cas d\'échec.');
        }
    }

    public function testDecreaseStockQuantiteInferieureAUnRefusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->creerProduit()->decreaseStock(0);
    }

    public function testIncreaseStock(): void
    {
        $produit = $this->creerProduit(1);
        $produit->increaseStock(4);

        self::assertSame(5, $produit->getStock());
    }

    public function testIncreaseStockQuantiteInferieureAUnRefusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->creerProduit()->increaseStock(0);
    }

    public function testInitializeStockRefuseLeNegatif(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->creerProduit()->initializeStock(-1);
    }

    public function testIsAvailable(): void
    {
        self::assertTrue($this->creerProduit(1)->isAvailable(), 'Actif avec stock : disponible.');
        self::assertFalse($this->creerProduit(0)->isAvailable(), 'Stock nul : indisponible.');
        self::assertFalse($this->creerProduit(3)->setIsActive(false)->isAvailable(), 'Inactif : indisponible.');
    }

    public function testSetImageFileMetAJourUpdatedAt(): void
    {
        $produit = $this->creerProduit();
        $avant = $produit->getUpdatedAt();
        usleep(2000);

        $fichier = new File(__FILE__, false);
        $produit->setImageFile($fichier);

        self::assertGreaterThan($avant, $produit->getUpdatedAt(), 'updatedAt doit avancer lors de l\'envoi d\'une image.');
    }

    public function testMarqueFacultative(): void
    {
        $produit = $this->creerProduit();
        self::assertNull($produit->getBrand());

        $produit->setBrand('Zildjian');
        self::assertSame('Zildjian', $produit->getBrand());
    }
}
