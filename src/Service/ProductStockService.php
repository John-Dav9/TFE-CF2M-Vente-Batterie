<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Product;
use App\Exception\StockAdjustmentException;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ajustement du stock d'un produit existant (back-office) par variation relative,
 * sous le même verrou pessimiste que le paiement : les deux opérations commutent.
 */
final class ProductStockService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductRepository $productRepository,
    ) {
    }

    /**
     * @param int $delta variation relative (+5 réception, -2 casse)
     *
     * @throws StockAdjustmentException si la variation est nulle ou rendrait le stock négatif
     */
    public function adjust(Product $product, int $delta): void
    {
        if (0 === $delta) {
            throw StockAdjustmentException::nullDelta();
        }

        // Aucune exception métier ne traverse wrapInTransaction() (elle fermerait l'EntityManager).
        $refused = $this->entityManager->wrapInTransaction(function () use ($product, $delta): ?array {
            // Relecture verrouillée : le stock en mémoire est écrasé par la valeur de la base.
            $this->productRepository->findLockedByIds([$product->getId()]);

            $stock = $product->getStock();
            if ($stock + $delta < 0) {
                return [$stock, $delta];
            }

            $delta > 0 ? $product->increaseStock($delta) : $product->decreaseStock(-$delta);

            return null;
        });

        if (null !== $refused) {
            throw StockAdjustmentException::wouldBeNegative($product->getName(), $refused[0], $refused[1]);
        }
    }
}
