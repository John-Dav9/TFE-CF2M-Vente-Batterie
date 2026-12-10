<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Méthodes gardées d'horodatage : la date n'est posable que dans le statut correspondant.
 */
final class OrderTransitionDatesTest extends TestCase
{
    /** Amène une commande dans un statut par réflexion (le marquage est réservé au workflow, test unitaire seulement). */
    private function commandeAuStatut(OrderStatus $statut): Order
    {
        $commande = new Order(new User('client@example.com', 'Jeanne', 'Dupont'));
        $commande->addProduct((new Product('Ride', (new Category('Rides'))->setParent(new Category('Cymbales')), 1000))->initializeStock(5), 1);
        $propriete = new \ReflectionProperty(Order::class, 'status');
        $propriete->setValue($commande, $statut);

        return $commande;
    }

    public function testDateDExpeditionPoseeQuandLaCommandeEstExpediee(): void
    {
        $commande = $this->commandeAuStatut(OrderStatus::Shipped);
        $date = new \DateTimeImmutable('2026-12-10 10:00:00');

        self::assertNull($commande->getShippedAt());
        $commande->markShippedAt($date);

        self::assertSame($date, $commande->getShippedAt());
    }

    public function testDateDeRemboursementPoseeQuandLaCommandeEstRemboursee(): void
    {
        $commande = $this->commandeAuStatut(OrderStatus::Refunded);
        $date = new \DateTimeImmutable('2026-12-10 10:00:00');

        self::assertNull($commande->getRefundedAt());
        $commande->markRefundedAt($date);

        self::assertSame($date, $commande->getRefundedAt());
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsHorsExpedition(): iterable
    {
        foreach ([OrderStatus::Cart, OrderStatus::PendingPayment, OrderStatus::Paid, OrderStatus::Cancelled, OrderStatus::Refunded] as $statut) {
            yield $statut->value => [$statut];
        }
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsHorsRemboursement(): iterable
    {
        foreach ([OrderStatus::Cart, OrderStatus::PendingPayment, OrderStatus::Paid, OrderStatus::Cancelled, OrderStatus::Shipped] as $statut) {
            yield $statut->value => [$statut];
        }
    }

    #[DataProvider('statutsHorsExpedition')]
    public function testMarkShippedAtRefuseeHorsStatutExpedie(OrderStatus $statut): void
    {
        $commande = $this->commandeAuStatut($statut);

        try {
            $commande->markShippedAt(new \DateTimeImmutable());
            self::fail('LogicException attendue.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('Impossible de dater l\'expédition', $e->getMessage());
        }
        self::assertNull($commande->getShippedAt(), 'Aucune date ne doit être posée.');
    }

    #[DataProvider('statutsHorsRemboursement')]
    public function testMarkRefundedAtRefuseeHorsStatutRembourse(OrderStatus $statut): void
    {
        $commande = $this->commandeAuStatut($statut);

        try {
            $commande->markRefundedAt(new \DateTimeImmutable());
            self::fail('LogicException attendue.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('Impossible de dater le remboursement', $e->getMessage());
        }
        self::assertNull($commande->getRefundedAt(), 'Aucune date ne doit être posée.');
    }
}
