<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Exception\OrderTransitionException;
use App\Factory\OrderFactory;
use App\Service\OrderService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderServiceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function service(): OrderService
    {
        return self::getContainer()->get(OrderService::class);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testAnnulationDUneCommandeEnAttenteEstPersistee(): void
    {
        $commande = OrderFactory::createOne(['status' => OrderStatus::PendingPayment]);

        $this->service()->cancel($commande);

        self::assertSame(OrderStatus::Cancelled, $commande->getStatus());
        $this->em()->clear();
        self::assertSame(OrderStatus::Cancelled, $this->em()->find(Order::class, $commande->getId())->getStatus(), 'Le statut annulé est bien écrit en base.');
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsNonAnnulables(): iterable
    {
        yield 'payée' => [OrderStatus::Paid];
        yield 'expédiée' => [OrderStatus::Shipped];
        yield 'déjà annulée' => [OrderStatus::Cancelled];
        yield 'remboursée' => [OrderStatus::Refunded];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('statutsNonAnnulables')]
    public function testAnnulationImpossibleLeveOrderTransitionException(OrderStatus $statut): void
    {
        $commande = OrderFactory::createOne(['status' => $statut]);

        try {
            $this->service()->cancel($commande);
            self::fail('OrderTransitionException attendue.');
        } catch (OrderTransitionException $e) {
            self::assertStringContainsString($commande->getReference(), $e->getMessage());
            self::assertStringContainsString('ne peut plus être annulée', $e->getMessage());
        }

        self::assertSame($statut, $commande->getStatus(), 'Le statut ne change pas.');
        self::assertTrue($this->em()->isOpen());
    }

    public function testCommandePayeeEntreTempsParAilleursEstRelueAvantAnnulation(): void
    {
        $commande = OrderFactory::createOne(['status' => OrderStatus::PendingPayment]);
        // Autre processus : la commande est payée en base alors que l'objet en mémoire est encore « en attente ».
        self::getContainer()->get(Connection::class)->executeStatement(
            'UPDATE customer_order SET status = :s WHERE id = :id',
            ['s' => 'paid', 'id' => $commande->getId()->toBinary()],
        );
        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus(), 'Préalable : l\'objet en mémoire est périmé.');

        try {
            $this->service()->cancel($commande);
            self::fail('OrderTransitionException attendue.');
        } catch (OrderTransitionException) {
            self::assertSame(OrderStatus::Paid, $commande->getStatus(), 'La relecture verrouillée a rafraîchi le statut.');
        }

        self::assertTrue($this->em()->isOpen(), 'Aucune exception ne traverse la transaction : l\'EntityManager reste ouvert.');
        $this->em()->clear();
        self::assertSame(OrderStatus::Paid, $this->em()->find(Order::class, $commande->getId())->getStatus(), 'Une commande payée n\'est pas annulée.');
    }
}
