<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Category>
 */
class CategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Category::class);
    }

    /**
     * Catégories racines avec leurs sous-catégories, triées par position puis nom.
     *
     * @return list<Category>
     */
    public function findRootsWithChildren(): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.children', 'child')
            ->addSelect('child')
            ->where('c.parent IS NULL')
            ->orderBy('c.position', 'ASC')
            ->addOrderBy('c.name', 'ASC')
            ->addOrderBy('child.position', 'ASC')
            ->addOrderBy('child.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
