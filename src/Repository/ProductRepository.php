<?php

declare(strict_types=1);

namespace App\Repository;

use App\Catalogue\ProductPage;
use App\Entity\Category;
use App\Entity\Product;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\Tools\Pagination\Paginator;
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
     * Page de produits actifs (tous, ou ceux d'une catégorie racine / sous-catégorie), filtrable par marque.
     */
    public function findActivePage(?Category $category, ?string $brand, int $page, int $perPage = 12): ProductPage
    {
        $page = max(1, $page);

        $qb = $this->createQueryBuilder('p')
            ->join('p.category', 'c')
            ->where('p.isActive = true')
            ->orderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.name', 'ASC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        if (null !== $category) {
            $qb->andWhere('c = :category OR c.parent = :category')->setParameter('category', $category);
        }

        if (null !== $brand && '' !== $brand) {
            $qb->andWhere('p.brand = :brand')->setParameter('brand', $brand);
        }

        $paginator = new Paginator($qb, fetchJoinCollection: false);

        return new ProductPage(array_values(iterator_to_array($paginator)), count($paginator), $page, $perPage);
    }

    /**
     * Derniers produits actifs ajoutés (page d'accueil).
     *
     * @return list<Product>
     */
    public function findLatestActive(int $limit = 8): array
    {
        return $this->createQueryBuilder('p')
            ->where('p.isActive = true')
            ->orderBy('p.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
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

    /**
     * Produits verrouillés en écriture (SELECT ... FOR UPDATE) et relus en base, sans filtre d'activité.
     * À appeler dans une transaction.
     *
     * @param list<Uuid> $uuids
     *
     * @return list<Product>
     */
    public function findLockedByIds(array $uuids): array
    {
        if ([] === $uuids) {
            return [];
        }

        return array_values($this->createQueryBuilder('p')
            ->where('p.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (Uuid $id): string => $id->toBinary(), $uuids), ArrayParameterType::BINARY)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            // Le stock des entités déjà chargées est écrasé par la valeur lue sous verrou.
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult());
    }

    /**
     * Nombre de produits actifs en rupture de stock (tableau de bord).
     */
    public function countActiveOutOfStock(): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.isActive = true')
            ->andWhere('p.stock = 0')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Nombre de produits actifs (tableau de bord).
     */
    public function countActive(): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.isActive = true')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
