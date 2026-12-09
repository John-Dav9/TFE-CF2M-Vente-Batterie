<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Repository\OrderRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Non-régression : lier une entité à identifiant UUID par setParameter() ne la convertissait pas en binaire
 * (résultat vide). Chaque test utilise au moins deux clients pour prouver le filtrage.
 */
final class OrderRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function repository(): OrderRepository
    {
        return self::getContainer()->get(OrderRepository::class);
    }

    private function viderLeCache(): void
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();
    }

    /**
     * @param list<Order> $commandes
     *
     * @return list<string>
     */
    private function references(array $commandes): array
    {
        return array_map(static fn (Order $o): string => $o->getReference(), $commandes);
    }

    public function testFindForCustomerNeRenvoieQueLesCommandesDuClientDuPlusRecentAuPlusAncien(): void
    {
        $claire = UserFactory::createOne();
        $thomas = UserFactory::createOne();
        $premiere = OrderFactory::createOne(['customer' => $claire]);
        OrderFactory::createOne(['customer' => $thomas]);
        $seconde = OrderFactory::createOne(['customer' => $claire]);
        OrderFactory::createOne(['customer' => $thomas]);
        $this->viderLeCache();

        $resultat = $this->repository()->findForCustomer($claire);

        self::assertSame([$seconde->getReference(), $premiere->getReference()], $this->references($resultat), 'Seules les commandes de Claire, la plus récente d\'abord.');
        self::assertCount(1, $resultat[0]->getItems(), 'Les lignes sont chargées avec la commande.');
    }

    public function testFindForCustomerSansCommandeRenvoieUneListeVide(): void
    {
        $claire = UserFactory::createOne();
        OrderFactory::createOne(['customer' => UserFactory::createOne()]);

        self::assertSame([], $this->repository()->findForCustomer($claire));
    }

    public function testFindRecentForCustomerLimiteAuxCommandesEtNonAuxLignesJointes(): void
    {
        $claire = UserFactory::createOne();
        $thomas = UserFactory::createOne();
        $creees = [];
        for ($i = 0; $i < 4; ++$i) {
            $creees[] = OrderFactory::createOne(['customer' => $claire]);
            OrderFactory::createOne(['customer' => $thomas]);
        }
        $this->viderLeCache();

        $resultat = $this->repository()->findRecentForCustomer($claire, 3);

        self::assertSame(
            [$creees[3]->getReference(), $creees[2]->getReference(), $creees[1]->getReference()],
            $this->references($resultat),
            'Les 3 commandes les plus récentes de Claire, sans celles de Thomas.',
        );
        self::assertCount(3, $resultat);
    }

    public function testFindRecentForCustomerAvecPlusieursLignesParCommandeRespecteLaLimite(): void
    {
        $claire = UserFactory::createOne();
        $produits = [
            \App\Factory\ProductFactory::createOne(['priceInCents' => 500, 'stock' => 10]),
            \App\Factory\ProductFactory::createOne(['priceInCents' => 700, 'stock' => 10]),
        ];
        for ($i = 0; $i < 3; ++$i) {
            OrderFactory::createOne(['customer' => $claire, 'lines' => [[$produits[0], 1], [$produits[1], 2]]]);
        }
        $this->viderLeCache();

        $resultat = $this->repository()->findRecentForCustomer($claire, 2);

        self::assertCount(2, $resultat, 'La limite porte sur les commandes, pas sur les lignes jointes.');
        self::assertCount(2, $resultat[0]->getItems());
    }

    public function testFindRecentForCustomerSansCommandeRenvoieUneListeVide(): void
    {
        $claire = UserFactory::createOne();
        OrderFactory::createOne(['customer' => UserFactory::createOne()]);

        self::assertSame([], $this->repository()->findRecentForCustomer($claire, 5));
    }

    public function testFindLatestPendingSinceFiltreParClientStatutEtDate(): void
    {
        $claire = UserFactory::createOne();
        $thomas = UserFactory::createOne();
        OrderFactory::createOne(['customer' => $claire, 'status' => OrderStatus::Cancelled]);
        OrderFactory::createOne(['customer' => $claire, 'status' => OrderStatus::Paid]);
        $enAttente = OrderFactory::createOne(['customer' => $claire, 'status' => OrderStatus::PendingPayment]);
        $deThomas = OrderFactory::createOne(['customer' => $thomas, 'status' => OrderStatus::PendingPayment]);
        $this->viderLeCache();

        $hier = new \DateTimeImmutable('-1 day');
        $trouvee = $this->repository()->findLatestPendingSince($claire, $hier);

        self::assertNotNull($trouvee);
        self::assertTrue($enAttente->getId()->equals($trouvee->getId()), 'La commande en attente de Claire, pas celle de Thomas.');
        self::assertFalse($deThomas->getId()->equals($trouvee->getId()));

        self::assertNull($this->repository()->findLatestPendingSince($claire, new \DateTimeImmutable('+1 hour')), 'Rien de créé après cette date.');
        self::assertNull($this->repository()->findLatestPendingSince(UserFactory::createOne(), $hier), 'Un client sans commande n\'a rien.');
    }
}
