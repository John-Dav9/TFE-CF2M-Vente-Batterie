<?php

declare(strict_types=1);

namespace App\Tests\Integration\Durcissement;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Message\ExpirePendingOrders;
use App\MessageHandler\ExpirePendingOrdersHandler;
use App\Repository\OrderRepository;
use App\Scheduler\MainSchedule;
use App\Service\OrderService;
use App\Service\PendingOrderExpirer;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Scheduler\Trigger\PeriodicalTrigger;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Expiration des commandes « en attente de paiement » (ADR 0005, décision 4) : annulation après 24 h,
 * jamais avant, commandes déjà payées ignorées ; horloge figée (MockClock).
 */
final class ExpirationCommandesTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const MAINTENANT = '2026-12-10 12:00:00';

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function expirer(): PendingOrderExpirer
    {
        return self::getContainer()->get(PendingOrderExpirer::class);
    }

    /** Antidate la commande par DBAL (createdAt est posé par le constructeur, sans setter). */
    private function antidater(Order $commande, string $modificateur): void
    {
        $date = (new \DateTimeImmutable(self::MAINTENANT))->modify($modificateur);
        self::getContainer()->get(Connection::class)->update('customer_order', ['created_at' => $date->format('Y-m-d H:i:s')], ['id' => $commande->getId()->toBinary()]);
    }

    private function statutEnBase(Order $commande): OrderStatus
    {
        $this->em()->clear();

        return $this->em()->find(Order::class, $commande->getId())->getStatus();
    }

    public function testCommandeEnAttenteDePlusDe24HEstAnnulee(): void
    {
        self::mockTime(self::MAINTENANT);
        $commande = OrderFactory::createOne(['status' => OrderStatus::PendingPayment]);
        $this->antidater($commande, '-24 hours -1 minute');
        $this->em()->clear();

        $nombre = $this->expirer()->expire(new \DateTimeImmutable(self::MAINTENANT));

        self::assertSame(1, $nombre);
        self::assertSame(OrderStatus::Cancelled, $this->statutEnBase($commande), 'Une commande de 24 h et 1 minute est annulée.');
    }

    public function testCommandeEnAttenteDeMoinsDe24HResteEnAttente(): void
    {
        self::mockTime(self::MAINTENANT);
        $commande = OrderFactory::createOne(['status' => OrderStatus::PendingPayment]);
        $this->antidater($commande, '-23 hours -59 minutes');
        $this->em()->clear();

        $nombre = $this->expirer()->expire(new \DateTimeImmutable(self::MAINTENANT));

        self::assertSame(0, $nombre);
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande), 'Avant 24 h, la commande n\'est pas touchée.');
    }

    public function testCommandePayeeEntreTempsEstIgnoree(): void
    {
        self::mockTime(self::MAINTENANT);
        $payee = OrderFactory::createOne(['status' => OrderStatus::Paid]);
        $expediee = OrderFactory::createOne(['status' => OrderStatus::Shipped]);
        $this->antidater($payee, '-3 days');
        $this->antidater($expediee, '-3 days');
        $this->em()->clear();

        $nombre = $this->expirer()->expire(new \DateTimeImmutable(self::MAINTENANT));

        self::assertSame(0, $nombre);
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($payee), 'Une commande payée n\'est jamais annulée.');
        self::assertSame(OrderStatus::Shipped, $this->statutEnBase($expediee));
    }

    public function testCommandeDevenuePayeeApresLaLectureEstIgnoreeSansErreur(): void
    {
        self::mockTime(self::MAINTENANT);
        $commande = OrderFactory::createOne(['status' => OrderStatus::Paid]);
        $depot = $this->createStub(OrderRepository::class);
        $depot->method('findPendingPaymentCreatedBefore')->willReturn([$commande]);
        $expirer = new PendingOrderExpirer($depot, self::getContainer()->get(OrderService::class), 'PT24H');

        $nombre = $expirer->expire(new \DateTimeImmutable(self::MAINTENANT));

        self::assertSame(0, $nombre, 'La commande payée entre la lecture et le verrou n\'est pas comptée.');
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande));
    }

    public function testSeulesLesCommandesExpireesSontAnnuleesParLot(): void
    {
        self::mockTime(self::MAINTENANT);
        $ancienne = OrderFactory::createOne();
        $recente = OrderFactory::createOne();
        $this->antidater($ancienne, '-2 days');
        $this->antidater($recente, '-1 hour');
        $this->em()->clear();

        $nombre = $this->expirer()->expire(new \DateTimeImmutable(self::MAINTENANT));

        self::assertSame(1, $nombre);
        self::assertSame(OrderStatus::Cancelled, $this->statutEnBase($ancienne));
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($recente));
    }

    public function testLeHandlerAppelleLeServiceAvecLHorlogeDuMoment(): void
    {
        self::mockTime(self::MAINTENANT);
        $commande = OrderFactory::createOne();
        $this->antidater($commande, '-25 hours');
        $this->em()->clear();

        (self::getContainer()->get(ExpirePendingOrdersHandler::class))(new ExpirePendingOrders());

        self::assertSame(OrderStatus::Cancelled, $this->statutEnBase($commande));
    }

    public function testLaCommandeAppelleLeServiceEtAfficheLeNombre(): void
    {
        self::mockTime(self::MAINTENANT);
        $commande = OrderFactory::createOne();
        $autre = OrderFactory::createOne();
        $this->antidater($commande, '-25 hours');
        $this->antidater($autre, '-26 hours');
        $this->em()->clear();

        $application = new Application(self::bootKernel());
        $testeur = new CommandTester($application->find('app:orders:expire-pending'));
        $code = $testeur->execute([]);

        self::assertSame(0, $code);
        self::assertStringContainsString('2 commande(s) expirée(s) annulée(s).', $testeur->getDisplay());
        self::assertSame(OrderStatus::Cancelled, $this->statutEnBase($commande));
        self::assertSame(OrderStatus::Cancelled, $this->statutEnBase($autre));
    }

    public function testLePlanningContientLeMessageToutesLes15Minutes(): void
    {
        $planning = (new MainSchedule(new ArrayAdapter()))->getSchedule();

        $messages = $planning->getRecurringMessages();

        self::assertCount(1, $messages);
        $message = $messages[0];
        $trigger = $message->getTrigger();
        self::assertInstanceOf(PeriodicalTrigger::class, $trigger);
        $debut = new \DateTimeImmutable('2026-12-10 12:00:00');
        $suivant = $trigger->getNextRunDate($debut);
        self::assertNotNull($suivant);
        self::assertSame(15 * 60, $suivant->getTimestamp() - $debut->getTimestamp(), 'Le prochain passage est 15 minutes plus tard.');
        $contexte = new \Symfony\Component\Scheduler\Generator\MessageContext('default', $message->getId(), $trigger, $debut, $suivant);
        $emis = iterator_to_array($message->getMessages($contexte), false);
        self::assertCount(1, $emis);
        self::assertInstanceOf(ExpirePendingOrders::class, $emis[0]);
    }

    public function testLeTempsDeVieParDefautEstDe24Heures(): void
    {
        self::assertSame('PT24H', self::getContainer()->getParameter('app.pending_order_ttl'));
    }
}
