<?php

declare(strict_types=1);

namespace App\DataFixtures;

use Doctrine\Bundle\FixturesBundle\Purger\ORMPurgerFactory;
use Doctrine\Bundle\FixturesBundle\Purger\PurgerFactory;
use Doctrine\Common\DataFixtures\Purger\ORMPurger;
use Doctrine\Common\DataFixtures\Purger\ORMPurgerInterface;
use Doctrine\Common\DataFixtures\Purger\PurgerInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\When;

/**
 * Purger des fixtures : vide les tables mappées (ORMPurger, mode DELETE) avec les contrôles de clés
 * étrangères suspendus. Nécessaire car `category.parent_id` est une FK auto-référencée en RESTRICT
 * (ADR 0001) : l'ordre de suppression de l'ORMPurger ne peut pas la respecter.
 * Seules les tables mappées sont vidées : `doctrine_migration_versions` et `messenger_messages` sont intactes.
 * Décore le purger par défaut du bundle (voir config/services.yaml), réservé à dev et test.
 */
/**
 * @implements PurgerFactory<ORMPurgerInterface>
 */
#[When('dev')]
#[When('test')]
final class ForeignKeyChecksPurgerFactory implements PurgerFactory
{
    public function __construct(private readonly ORMPurgerFactory $inner)
    {
    }

    public function createForEntityManager(
        ?string $emName,
        EntityManagerInterface $em,
        array $excluded = [],
        bool $purgeWithTruncate = false,
    ): PurgerInterface {
        $purger = $this->inner->createForEntityManager($emName, $em, $excluded, $purgeWithTruncate);

        return new class($purger, $em) implements ORMPurgerInterface {
            public function __construct(
                private readonly ORMPurger $purger,
                private EntityManagerInterface $em,
            ) {
            }

            public function setEntityManager(EntityManagerInterface $em): void
            {
                $this->em = $em;
                $this->purger->setEntityManager($em);
            }

            public function purge(): void
            {
                $connexion = $this->em->getConnection();
                $connexion->executeStatement('SET FOREIGN_KEY_CHECKS=0');
                try {
                    $this->purger->purge();
                } finally {
                    $connexion->executeStatement('SET FOREIGN_KEY_CHECKS=1');
                }
            }
        };
    }
}
