<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Product;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * Produits actifs d'une catégorie : une sous-catégorie, ou une racine (produits de ses sous-catégories).
     *
     * @return list<Product>
     */
    public function findActiveByCategory(Category $category, ?string $brand = null): array
    {
        $qb = $this->createQueryBuilder('p')
            ->join('p.category', 'c')
            ->where('p.isActive = true')
            ->andWhere('c = :category OR c.parent = :category')
            ->setParameter('category', $category)
            ->orderBy('p.createdAt', 'DESC');

        if (null !== $brand && '' !== $brand) {
            $qb->andWhere('p.brand = :brand')->setParameter('brand', $brand);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Produits actifs correspondant à une liste d'UUID (ex. contenu du panier).
     *
     * @param list<string|Uuid> $uuids
     *
     * @return list<Product>
     */
    public function findActiveByIds(array $uuids): array
    {
        if ([] === $uuids) {
            return [];
        }

        return $this->createQueryBuilder('p')
            ->where('p.id IN (:ids)')
            ->andWhere('p.isActive = true')
            // BINARY(16) sur MariaDB : les UUID sont passés sous forme binaire.
            ->setParameter('ids', array_map(
                static fn (string|Uuid $id): string => ($id instanceof Uuid ? $id : Uuid::fromString($id))->toBinary(),
                $uuids,
            ), ArrayParameterType::BINARY)
            ->getQuery()
            ->getResult();
    }

    /**
     * Marques distinctes des produits actifs (filtre du catalogue).
     *
     * @return list<string>
     */
    public function findDistinctBrands(): array
    {
        $rows = $this->createQueryBuilder('p')
            ->select('DISTINCT p.brand')
            ->where('p.isActive = true')
            ->andWhere('p.brand IS NOT NULL')
            ->orderBy('p.brand', 'ASC')
            ->getQuery()
            ->getSingleColumnResult();

        return array_values($rows);
    }
}
