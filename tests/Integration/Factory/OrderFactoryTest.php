<?php

declare(strict_types=1);

namespace App\Tests\Integration\Factory;

use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Documente le comportement réel de OrderFactory : les états payés passent par la transition « pay »,
 * donc les écouteurs de completed.pay s'exécutent (stock décrémenté, paidAt renseigné, email envoyé).
 */
final class OrderFactoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testCommandePayeeDecrementeLeStockDateLePaiementEtEnvoieUnEmail(): void
    {
        $ride = ProductFactory::createOne(['stock' => 10, 'priceInCents' => 1000]);

        $commande = OrderFactory::createOne(['status' => OrderStatus::Paid, 'lines' => [[$ride, 4]]]);

        self::assertSame(OrderStatus::Paid, $commande->getStatus());
        self::assertNotNull($commande->getPaidAt(), 'paidAt est renseigné par le subscriber.');
        self::assertSame(6, $ride->getStock(), 'Le stock est décrémenté à la création de la commande payée.');
        self::assertEmailCount(1);
    }

    public function testCommandeEnAttenteNeToucheNiAuStockNiAuxEmails(): void
    {
        $ride = ProductFactory::createOne(['stock' => 10]);

        $commande = OrderFactory::createOne(['lines' => [[$ride, 4]]]);

        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertNull($commande->getPaidAt());
        self::assertSame(10, $ride->getStock());
        self::assertEmailCount(0);
    }

    public function testCommandeExpedieeEtRembourseeTraversentLaTransitionPay(): void
    {
        $ride = ProductFactory::createOne(['stock' => 10]);

        $expediee = OrderFactory::createOne(['status' => OrderStatus::Shipped, 'lines' => [[$ride, 1]]]);
        $remboursee = OrderFactory::createOne(['status' => OrderStatus::Refunded, 'lines' => [[$ride, 1]]]);

        self::assertSame(OrderStatus::Shipped, $expediee->getStatus());
        self::assertSame(OrderStatus::Refunded, $remboursee->getStatus());
        self::assertNotNull($expediee->getPaidAt());
        self::assertNotNull($remboursee->getPaidAt());
        self::assertNotNull($expediee->getShippedAt(), 'shippedAt est posé par le subscriber de completed.ship.');
        self::assertNull($expediee->getRefundedAt());
        self::assertNotNull($remboursee->getRefundedAt(), 'refundedAt est posé par le subscriber de completed.refund.');
        self::assertNull($remboursee->getShippedAt());
        self::assertSame(8, $ride->getStock(), 'Deux commandes payées : deux décréments (aucune restitution au remboursement pour l\'instant).');

        // Quatre emails : paiement + expédition pour la première, paiement + remboursement pour la seconde.
        self::assertEmailCount(4);
        $objets = array_map(static fn (\Symfony\Component\Mime\RawMessage $m): string => $m instanceof \Symfony\Component\Mime\Email ? (string) $m->getSubject() : '', self::getMailerMessages());
        self::assertSame([
            'Confirmation de votre commande '.$expediee->getReference(),
            'Expédition de votre commande '.$expediee->getReference(),
            'Confirmation de votre commande '.$remboursee->getReference(),
            'Remboursement de votre commande '.$remboursee->getReference(),
        ], $objets, 'Chaque transition envoie son propre email, dans l\'ordre.');
    }

    public function testCommandePayeeAvecStockInsuffisantEstRefuseeParLEntite(): void
    {
        $ride = ProductFactory::createOne(['stock' => 1]);

        $this->expectException(\App\Exception\InsufficientStockException::class);

        OrderFactory::createOne(['status' => OrderStatus::Paid, 'lines' => [[$ride, 5]]]);
    }
}
