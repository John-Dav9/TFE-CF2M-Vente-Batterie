<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Product;
use App\Exception\StockAdjustmentException;
use App\Factory\ProductFactory;
use App\Service\ProductStockService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ProductStockServiceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function service(): ProductStockService
    {
        return self::getContainer()->get(ProductStockService::class);
    }

    private function stockEnBase(Product $produit): int
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Product::class, $produit->getId())->getStock();
    }

    public function testReceptionAugmenteLeStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);

        $this->service()->adjust($produit, 5);

        self::assertSame(15, $produit->getStock());
        self::assertSame(15, $this->stockEnBase($produit), 'Le stock augmenté est écrit en base.');
    }

    public function testCasseDiminueLeStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);

        $this->service()->adjust($produit, -2);

        self::assertSame(8, $this->stockEnBase($produit));
    }

    public function testRamenerLeStockExactementAZeroEstAutorise(): void
    {
        $produit = ProductFactory::createOne(['stock' => 3]);

        $this->service()->adjust($produit, -3);

        self::assertSame(0, $this->stockEnBase($produit));
    }

    public function testStockNegatifRefuseEtStockInchange(): void
    {
        $produit = ProductFactory::createOne(['stock' => 2]);

        try {
            $this->service()->adjust($produit, -3);
            self::fail('StockAdjustmentException attendue.');
        } catch (StockAdjustmentException $e) {
            self::assertStringContainsString('négatif', $e->getMessage());
            self::assertStringContainsString($produit->getName(), $e->getMessage());
        }

        self::assertSame(2, $produit->getStock(), 'Stock en mémoire inchangé.');
        self::assertSame(2, $this->stockEnBase($produit), 'Stock en base inchangé.');
        self::assertTrue(self::getContainer()->get(EntityManagerInterface::class)->isOpen(), 'L\'EntityManager reste ouvert.');
    }

    public function testVariationNulleRefusee(): void
    {
        $produit = ProductFactory::createOne(['stock' => 4]);

        try {
            $this->service()->adjust($produit, 0);
            self::fail('StockAdjustmentException attendue.');
        } catch (StockAdjustmentException $e) {
            self::assertStringContainsString('ne peut pas être nulle', $e->getMessage());
        }

        self::assertSame(4, $this->stockEnBase($produit));
    }

    public function testLAjustementRelitLeStockVerrouilleEnBase(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        // Un autre processus (paiement) a décrémenté le stock en base ; l'objet en mémoire est périmé.
        self::getContainer()->get(\Doctrine\DBAL\Connection::class)->executeStatement(
            'UPDATE product SET stock = 6 WHERE id = :id',
            ['id' => $produit->getId()->toBinary()],
        );

        $this->service()->adjust($produit, 5);

        self::assertSame(11, $this->stockEnBase($produit), 'La variation s\'applique au stock réel (6 + 5), pas à la valeur périmée.');
    }
}
