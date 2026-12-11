<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Exception\OrderTransitionException;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\OrderService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * OrderService::ship() / refund() : transition, horodatage (horloge simulée) et email, ou refus sans effet de bord.
 */
final class OrderServiceShipRefundTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
    }

    private function service(): OrderService
    {
        return self::getContainer()->get(OrderService::class);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * @return list<Email>
     */
    private function emails(): array
    {
        return array_values(array_filter(self::getMailerMessages(), static fn ($m): bool => $m instanceof Email));
    }

    public function testExpeditionDUneCommandePayeeEstPersistee(): void
    {
        $commande = OrderFactory::createOne(['status' => OrderStatus::Paid]);

        $this->service()->ship($commande);

        self::assertSame(OrderStatus::Shipped, $commande->getStatus());
        $this->em()->clear();
        $relue = $this->em()->find(Order::class, $commande->getId());
        self::assertSame(OrderStatus::Shipped, $relue->getStatus(), 'Le statut expédié est écrit en base.');
        self::assertNotNull($relue->getShippedAt(), 'La date d\'expédition est écrite en base.');
        self::assertNull($relue->getRefundedAt());
    }

    public function testLaDateDExpeditionVientDeLHorloge(): void
    {
        $commande = OrderFactory::createOne(['status' => OrderStatus::Paid]);
        $maintenant = new \DateTimeImmutable('2030-05-06 07:08:09');
        Clock::set(new MockClock($maintenant));

        $this->service()->ship($commande);

        self::assertEquals($maintenant, $commande->getShippedAt(), 'La date posée est celle de l\'horloge.');
    }

    public function testRemboursementDUneCommandePayeeOuExpedieeEstPersiste(): void
    {
        foreach ([OrderStatus::Paid, OrderStatus::Shipped] as $statut) {
            $commande = OrderFactory::createOne(['status' => $statut]);
            $maintenant = new \DateTimeImmutable('2031-01-02 03:04:05');
            Clock::set(new MockClock($maintenant));

            $this->service()->refund($commande);

            self::assertSame(OrderStatus::Refunded, $commande->getStatus(), \sprintf('Remboursement depuis « %s ».', $statut->value));
            self::assertEquals($maintenant, $commande->getRefundedAt());
            $this->em()->clear();
            $relue = $this->em()->find(Order::class, $commande->getId());
            self::assertSame(OrderStatus::Refunded, $relue->getStatus());
            self::assertNotNull($relue->getRefundedAt());
        }
    }

    public function testLeRemboursementNeRemetPasLeStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $commande = OrderFactory::createOne(['status' => OrderStatus::Paid, 'lines' => [[$produit, 3]]]);
        self::assertSame(7, $produit->getStock());

        $this->service()->refund($commande);

        $this->em()->clear();
        self::assertSame(7, $this->em()->find(Product::class, $produit->getId())->getStock(), 'Le stock reste décrémenté après remboursement.');
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsNonExpediables(): iterable
    {
        yield 'en attente' => [OrderStatus::PendingPayment];
        yield 'déjà expédiée' => [OrderStatus::Shipped];
        yield 'annulée' => [OrderStatus::Cancelled];
        yield 'remboursée' => [OrderStatus::Refunded];
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsNonRemboursables(): iterable
    {
        yield 'en attente' => [OrderStatus::PendingPayment];
        yield 'annulée' => [OrderStatus::Cancelled];
        yield 'déjà remboursée' => [OrderStatus::Refunded];
    }

    #[DataProvider('statutsNonExpediables')]
    public function testExpeditionImpossibleLeveUneExceptionSansEmailNiDate(OrderStatus $statut): void
    {
        $commande = OrderFactory::createOne(['status' => $statut]);
        $avant = \count($this->emails());
        $dateAvant = $commande->getShippedAt();

        try {
            $this->service()->ship($commande);
            self::fail('OrderTransitionException attendue.');
        } catch (OrderTransitionException $e) {
            self::assertStringContainsString($commande->getReference(), $e->getMessage());
            self::assertStringContainsString('ne peut pas être expédiée', $e->getMessage());
        }

        self::assertSame($statut, $commande->getStatus(), 'Le statut ne change pas.');
        self::assertEquals($dateAvant, $commande->getShippedAt(), 'Aucune date d\'expédition n\'est posée.');
        self::assertCount($avant, $this->emails(), 'Aucun email supplémentaire.');
        self::assertTrue($this->em()->isOpen());
    }

    #[DataProvider('statutsNonRemboursables')]
    public function testRemboursementImpossibleLeveUneExceptionSansEmailNiDate(OrderStatus $statut): void
    {
        $commande = OrderFactory::createOne(['status' => $statut]);
        $avant = \count($this->emails());
        $dateAvant = $commande->getRefundedAt();

        try {
            $this->service()->refund($commande);
            self::fail('OrderTransitionException attendue.');
        } catch (OrderTransitionException $e) {
            self::assertStringContainsString($commande->getReference(), $e->getMessage());
            self::assertStringContainsString('ne peut pas être remboursée', $e->getMessage());
        }

        self::assertSame($statut, $commande->getStatus());
        self::assertEquals($dateAvant, $commande->getRefundedAt(), 'La date de remboursement n\'est pas modifiée.');
        self::assertCount($avant, $this->emails(), 'Aucun email supplémentaire.');
        self::assertTrue($this->em()->isOpen());
    }

    public function testUnEmailPartVersLeClientALExpedition(): void
    {
        $client = UserFactory::createOne(['email' => 'claire@test.local', 'firstName' => 'Claire', 'lastName' => 'Martin']);
        $commande = OrderFactory::createOne(['customer' => $client, 'status' => OrderStatus::Paid]);
        $avant = \count($this->emails());

        $this->service()->ship($commande);

        $emails = $this->emails();
        self::assertCount($avant + 1, $emails, 'Exactement un email d\'expédition.');
        $email = end($emails);
        self::assertEmailAddressContains($email, 'to', 'claire@test.local');
        self::assertEmailAddressContains($email, 'from', 'boutique@rythme-et-frappe.test');
        self::assertEmailSubjectContains($email, 'Expédition de votre commande '.$commande->getReference());
        foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $corps) {
            self::assertStringContainsString($commande->getReference(), $corps);
            self::assertStringContainsString('12 rue de la Paix', $corps, 'Adresse de livraison.');
        }
    }

    public function testUnEmailPartVersLeClientAuRemboursement(): void
    {
        $client = UserFactory::createOne(['email' => 'thomas@test.local']);
        $produit = ProductFactory::createOne(['stock' => 10, 'priceInCents' => 1999, 'name' => 'Ride Zildjian K']);
        $commande = OrderFactory::createOne(['customer' => $client, 'status' => OrderStatus::Paid, 'lines' => [[$produit, 3]]]);
        $avant = \count($this->emails());

        $this->service()->refund($commande);

        $emails = $this->emails();
        self::assertCount($avant + 1, $emails, 'Exactement un email de remboursement.');
        $email = end($emails);
        self::assertEmailAddressContains($email, 'to', 'thomas@test.local');
        self::assertEmailSubjectContains($email, 'Remboursement de votre commande '.$commande->getReference());
        foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $corps) {
            self::assertStringContainsString($commande->getReference(), $corps);
            self::assertStringContainsString('59,97', $corps, 'Montant remboursé = total de la commande.');
        }
    }
}
