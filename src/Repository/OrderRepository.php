<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends ServiceEntityRepository<Order>
 */
class OrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Order::class);
    }

    /**
     * Commandes d'un client, de la plus récente à la plus ancienne (lignes chargées).
     *
     * @return list<Order>
     */
    public function findForCustomer(User $customer): array
    {
        return $this->findRecentForCustomer($customer, null);
    }

    /**
     * Les dernières commandes d'un client (toutes si $limit est null).
     *
     * @return list<Order>
     */
    public function findRecentForCustomer(User $customer, ?int $limit = 5): array
    {
        $qb = $this->createQueryBuilder('o')
            ->leftJoin('o.items', 'i')
            ->addSelect('i')
            ->where('o.customer = :customer')
            ->setParameter('customer', $customer->getId(), UuidType::NAME)
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC');

        if (null === $limit) {
            return array_values($qb->getQuery()->getResult());
        }

        // Limite portée sur les commandes (et non sur les lignes jointes) : identifiants (binaires) d'abord.
        $ids = $this->createQueryBuilder('o')
            ->select('o.id')
            ->where('o.customer = :customer')
            ->setParameter('customer', $customer->getId(), UuidType::NAME)
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult();

        if ([] === $ids) {
            return [];
        }

        return array_values($qb->andWhere('o.id IN (:ids)')->setParameter('ids', $ids, ArrayParameterType::BINARY)->getQuery()->getResult());
    }

    /**
     * Dernière commande en attente de paiement créée depuis la date donnée.
     */
    public function findLatestPendingSince(User $customer, \DateTimeImmutable $since): ?Order
    {
        return $this->createQueryBuilder('o')
            ->where('o.customer = :customer')
            ->andWhere('o.status = :status')
            ->andWhere('o.createdAt >= :since')
            ->setParameter('customer', $customer->getId(), UuidType::NAME)
            ->setParameter('status', OrderStatus::PendingPayment)
            ->setParameter('since', $since)
            ->orderBy('o.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Nombre de commandes dans un statut donné (tableau de bord).
     */
    public function countByStatus(OrderStatus $status): int
    {
        return (int) $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->where('o.status = :status')
            ->setParameter('status', $status)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
