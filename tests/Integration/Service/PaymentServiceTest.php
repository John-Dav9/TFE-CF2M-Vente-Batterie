<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Payment\PaymentOutcome;
use App\Service\PaymentService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PaymentServiceTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private function service(): PaymentService
    {
        return self::getContainer()->get(PaymentService::class);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function produit(int $stock, int $prix = 1500): Product
    {
        return ProductFactory::createOne(['priceInCents' => $prix, 'stock' => $stock]);
    }

    /** Relit la commande depuis la base (état réellement persisté). */
    private function relire(Order $commande): Order
    {
        $this->em()->clear();

        return $this->em()->find(Order::class, $commande->getId());
    }

    private function stockEnBase(Product $produit): int
    {
        return (int) self::getContainer()->get(Connection::class)->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
    }

    public function testSuccesPayeLaCommandeDatePaiementEtDecrementeLeStock(): void
    {
        $maintenant = self::mockTime('2026-12-09 14:30:00');
        $ride = $this->produit(10);
        $peau = $this->produit(5);
        $commande = OrderFactory::createOne(['lines' => [[$ride, 3], [$peau, 2]]]);

        $resultat = $this->service()->handleOutcome($commande, PaymentOutcome::Succeeded);

        self::assertTrue($resultat->applied);
        self::assertSame('success', $resultat->flashType);
        $relue = $this->relire($commande);
        self::assertSame(OrderStatus::Paid, $relue->getStatus());
        self::assertEquals(\DateTimeImmutable::createFromInterface($maintenant->now()), $relue->getPaidAt(), 'paidAt vient de l\'horloge.');
        self::assertSame(7, $this->stockEnBase($ride), 'Stock du ride : 10 - 3.');
        self::assertSame(3, $this->stockEnBase($peau), 'Stock de la peau : 5 - 2.');
        self::assertEmailCount(1);
    }

    public function testSuccesAvecDeuxLignesDuMemeProduitDecrementeLaSomme(): void
    {
        $ride = $this->produit(10);
        $commande = OrderFactory::createOne(['lines' => [[$ride, 3], [$ride, 4]]]);

        $resultat = $this->service()->handleOutcome($commande, PaymentOutcome::Succeeded);

        self::assertTrue($resultat->applied);
        self::assertSame(3, $this->stockEnBase($ride), '10 - (3 + 4) : chaque ligne est décomptée une fois.');
        self::assertSame(OrderStatus::Paid, $this->relire($commande)->getStatus());
    }

    public function testDeuxLignesDuMemeProduitDepassantLeStockAgregeBloquentLePaiement(): void
    {
        $ride = $this->produit(5);
        $commande = OrderFactory::createOne(['lines' => [[$ride, 3], [$ride, 3]]]);

        $resultat = $this->service()->handleOutcome($commande, PaymentOutcome::Succeeded);

        self::assertFalse($resultat->applied, 'Chaque ligne passerait seule (3 <= 5) mais pas la somme (6 > 5).');
        self::assertStringContainsString('Stock insuffisant', $resultat->message);
        self::assertSame(5, $this->stockEnBase($ride));
        self::assertSame(OrderStatus::PendingPayment, $this->relire($commande)->getStatus());
        self::assertEmailCount(0);
    }

    public function testStockExactementEgalALaQuantiteEstAccepte(): void
    {
        $ride = $this->produit(3);
        $commande = OrderFactory::createOne(['lines' => [[$ride, 3]]]);

        $resultat = $this->service()->handleOutcome($commande, PaymentOutcome::Succeeded);

        self::assertTrue($resultat->applied);
        self::assertSame(0, $this->stockEnBase($ride));
    }

    public function testEchecNeChangeRien(): void
    {
        $ride = $this->produit(10);
        $commande = OrderFactory::createOne(['lines' => [[$ride, 2]]]);

        $resultat = $this->service()->handleOutcome($commande, PaymentOutcome::Failed);

        self::assertFalse($resultat->applied);
        self::assertSame('error', $resultat->flashType);
        self::assertStringContainsString('fonds insuffisants', $resultat->message);
        $relue = $this->relire($commande);
        self::assertSame(OrderStatus::PendingPayment, $relue->getStatus());
        self::assertNull($relue->getPaidAt());
        self::assertSame(10, $this->stockEnBase($ride));
        self::assertEmailCount(0);
    }

    public function testEchecPuisSuccesPaieLaCommande(): void
    {
        $ride = $this->produit(10);
        $commande = OrderFactory::createOne(['lines' => [[$ride, 2]]]);

        $this->service()->handleOutcome($commande, PaymentOutcome::Failed);
        $resultat = $this->service()->handleOutcome($commande, PaymentOutcome::Succeeded);

        self::assertTrue($resultat->applied);
        self::assertSame(8, $this->stockEnBase($ride));
    }

    public function testAbandonAnnuleLaCommandeSansToucherAuStock(): void
    {
        $ride = $this->produit(10);
        $commande = OrderFactory::createOne(['lines' => [[$ride, 2]]]);

        $resultat = $this->service()->handleOutcome($commande, PaymentOutcome::Abandoned);

        self::assertTrue($resultat->applied);
        self::assertSame('info', $resultat->flashType);
        self::assertSame(OrderStatus::Cancelled, $this->relire($commande)->getStatus());
        self::assertSame(10, $this->stockEnBase($ride));
        self::assertEmailCount(0);
    }

    public function testStockInsuffisantLaisseLaCommandeEnAttente(): void
    {
        $ride = $this->produit(10);
        $commande = OrderFactory::createOne(['lines' => [[$ride, 4]]]);
        // Autre client : le stock tombe à 3 en base, l'objet en mémoire affiche encore 10.
        self::getContainer()->get(Connection::class)->executeStatement('UPDATE product SET stock = 3 WHERE id = :id', ['id' => $ride->getId()->toBinary()]);

        $resultat = $this->service()->handleOutcome($commande, PaymentOutcome::Succeeded);

        self::assertFalse($resultat->applied);
        self::assertSame('error', $resultat->flashType);
        self::assertStringContainsString('Stock insuffisant pour', $resultat->message);
        self::assertStringContainsString($ride->getName(), $resultat->message);
        $relue = $this->relire($commande);
        self::assertSame(OrderStatus::PendingPayment, $relue->getStatus());
        self::assertNull($relue->getPaidAt());
        self::assertSame(3, $this->stockEnBase($ride), 'Stock inchangé (relu sous verrou).');
        self::assertEmailCount(0);
        self::assertTrue($this->em()->isOpen(), 'Un échec métier ne ferme pas l\'EntityManager.');
    }

    public function testStockInsuffisantSurUneSeuleLigneNeDecrementeAucunProduit(): void
    {
        $ride = $this->produit(10);
        $peau = $this->produit(1);
        $commande = OrderFactory::createOne(['lines' => [[$ride, 2], [$peau, 1]]]);
        self::getContainer()->get(Connection::class)->executeStatement('UPDATE product SET stock = 0 WHERE id = :id', ['id' => $peau->getId()->toBinary()]);

        $resultat = $this->service()->handleOutcome($commande, PaymentOutcome::Succeeded);

        self::assertFalse($resultat->applied);
        self::assertSame(10, $this->stockEnBase($ride), 'Tout ou rien : le produit disponible n\'est pas décrémenté.');
        self::assertSame(0, $this->stockEnBase($peau));
        self::assertSame(OrderStatus::PendingPayment, $this->relire($commande)->getStatus());
    }

    public function testProduitSupprimeEmpecheLePaiementSansTransition(): void
    {
        $ride = $this->produit(10);
        $commande = OrderFactory::createOne(['lines' => [[$ride, 2]]]);
        $id = $commande->getId();
        self::getContainer()->get(Connection::class)->executeStatement('DELETE FROM product WHERE id = :id', ['id' => $ride->getId()->toBinary()]);
        $this->em()->clear();
        $commande = $this->em()->find(Order::class, $id);
        $premiere = $commande->getItems()->first();
        self::assertNotFalse($premiere);
        self::assertNull($premiere->getProduct(), 'Préalable : product_id est passé à NULL.');

        $resultat = $this->service()->handleOutcome($commande, PaymentOutcome::Succeeded);

        self::assertFalse($resultat->applied);
        self::assertStringContainsString('n\'est plus disponible', $resultat->message);
        self::assertStringContainsString($premiere->getProductName(), $resultat->message);
        self::assertSame(OrderStatus::PendingPayment, $this->relire($commande)->getStatus());
        self::assertEmailCount(0);
        self::assertTrue($this->em()->isOpen());
    }

    public function testProduitDesactiveEntreCheckoutEtPaiementBloqueLePaiement(): void
    {
        $ride = $this->produit(10);
        $commande = OrderFactory::createOne(['lines' => [[$ride, 2]]]);
        self::getContainer()->get(Connection::class)->executeStatement('UPDATE product SET is_active = 0 WHERE id = :id', ['id' => $ride->getId()->toBinary()]);

        $resultat = $this->service()->handleOutcome($commande, PaymentOutcome::Succeeded);

        self::assertFalse($resultat->applied);
        self::assertSame('error', $resultat->flashType);
        self::assertStringStartsWith(\sprintf('« %s » n\'est plus disponible à la vente.', $ride->getName()), $resultat->message);
        self::assertStringContainsString('n\'est plus disponible à la vente', $resultat->message);
        $relue = $this->relire($commande);
        self::assertSame(OrderStatus::PendingPayment, $relue->getStatus());
        self::assertNull($relue->getPaidAt());
        self::assertSame(10, $this->stockEnBase($ride));
        self::assertEmailCount(0);
        self::assertTrue($this->em()->isOpen());
    }

    public function testCommandeDejaPayeeNeDecrementePasUneSecondeFois(): void
    {
        $ride = $this->produit(10);
        $commande = OrderFactory::createOne(['lines' => [[$ride, 2]]]);

        $this->service()->handleOutcome($commande, PaymentOutcome::Succeeded);
        $second = $this->service()->handleOutcome($commande, PaymentOutcome::Succeeded);

        self::assertFalse($second->applied);
        self::assertStringContainsString('n\'est plus en attente de paiement', $second->message);
        self::assertSame(8, $this->stockEnBase($ride), 'Un seul décrément.');
        self::assertEmailCount(1);
        self::assertTrue($this->em()->isOpen());
    }

    public function testCommandePayeeEntreTempsParAilleursEstRelueSousVerrou(): void
    {
        $ride = $this->produit(10);
        $commande = OrderFactory::createOne(['lines' => [[$ride, 2]]]);
        self::getContainer()->get(Connection::class)->executeStatement('UPDATE customer_order SET status = \'paid\' WHERE id = :id', ['id' => $commande->getId()->toBinary()]);

        $resultat = $this->service()->handleOutcome($commande, PaymentOutcome::Succeeded);

        self::assertFalse($resultat->applied);
        self::assertSame(10, $this->stockEnBase($ride));
        self::assertEmailCount(0);
        self::assertTrue($this->em()->isOpen());
    }

    public function testEchecEtAbandonSurCommandeDejaPayeeSontRefuses(): void
    {
        $commande = OrderFactory::createOne(['status' => OrderStatus::Paid]);

        $echec = $this->service()->handleOutcome($commande, PaymentOutcome::Failed);
        $abandon = $this->service()->handleOutcome($commande, PaymentOutcome::Abandoned);

        self::assertFalse($echec->applied);
        self::assertStringContainsString('n\'est plus en attente de paiement', $echec->message);
        self::assertFalse($abandon->applied);
        self::assertStringContainsString('n\'est plus en attente de paiement', $abandon->message);
        self::assertSame(OrderStatus::Paid, $this->relire($commande)->getStatus());
    }
}
