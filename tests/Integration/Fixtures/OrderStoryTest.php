<?php

declare(strict_types=1);

namespace App\Tests\Integration\Fixtures;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Enum\ShippingCountry;
use App\Story\AppStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Commandes de démonstration chargées par AppStory → OrderStory.
 */
final class OrderStoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private EntityManagerInterface $em;

    /** @var list<Order> */
    private array $commandes;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        AppStory::load();
        $this->em->clear();
        $this->commandes = $this->em->getRepository(Order::class)->findAll();
    }

    /**
     * @return list<Order>
     */
    private function parStatut(OrderStatus $statut): array
    {
        return array_values(array_filter($this->commandes, static fn (Order $o): bool => $o->getStatus() === $statut));
    }

    public function testRepartitionDesStatuts(): void
    {
        self::assertCount(7, $this->commandes);
        self::assertCount(2, $this->parStatut(OrderStatus::PendingPayment));
        self::assertCount(2, $this->parStatut(OrderStatus::Paid));
        self::assertCount(1, $this->parStatut(OrderStatus::Shipped));
        self::assertCount(1, $this->parStatut(OrderStatus::Cancelled));
        self::assertCount(1, $this->parStatut(OrderStatus::Refunded));
    }

    public function testDatesPresentesSelonLeStatut(): void
    {
        foreach ($this->commandes as $commande) {
            $statut = $commande->getStatus();
            $message = \sprintf('Commande %s (%s)', $commande->getReference(), $statut->value);

            $payee = \in_array($statut, [OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Refunded], true);
            self::assertSame($payee, null !== $commande->getPaidAt(), $message.' : paidAt.');
            self::assertSame(OrderStatus::Shipped === $statut, null !== $commande->getShippedAt(), $message.' : shippedAt.');
            self::assertSame(OrderStatus::Refunded === $statut, null !== $commande->getRefundedAt(), $message.' : refundedAt.');
        }
    }

    public function testRepartitionSurLesTroisClientsDeDemo(): void
    {
        $clients = array_unique(array_map(static fn (Order $o): string => $o->getCustomer()->getEmail(), $this->commandes));
        sort($clients);

        self::assertSame(['amina@demo.test', 'claire@demo.test', 'thomas@demo.test'], $clients);
    }

    public function testLesQuatrePaysSontCouvertsAvecDesCodesPostauxValides(): void
    {
        $pays = [];
        foreach ($this->commandes as $commande) {
            $adresse = $commande->getShippingAddress();
            $enum = ShippingCountry::tryFrom($adresse->country);
            self::assertNotNull($enum, \sprintf('Pays livré attendu pour %s.', $commande->getReference()));
            self::assertSame(1, preg_match($enum->postalCodePattern(), $adresse->postalCode), \sprintf('Code postal « %s » invalide pour %s.', $adresse->postalCode, $enum->value));
            $pays[$enum->value] = true;
        }

        self::assertEqualsCanonicalizing(['BE', 'FR', 'NL', 'ES'], array_keys($pays));
    }

    public function testLignesEtTotauxEnCentimes(): void
    {
        foreach ($this->commandes as $commande) {
            self::assertGreaterThanOrEqual(1, $commande->getItems()->count());
            self::assertLessThanOrEqual(3, $commande->getItems()->count());
            $somme = 0;
            foreach ($commande->getItems() as $ligne) {
                self::assertContains($ligne->getQuantity(), [1, 2]);
                self::assertIsInt($ligne->getUnitPriceInCents());
                $somme += $ligne->getUnitPriceInCents() * $ligne->getQuantity();
            }
            self::assertSame($somme, $commande->getTotalInCents(), 'Total = somme des lignes, en centimes.');
        }
    }

    public function testAucunStockNegatifEtLesCommandesPayeesOntDecremente(): void
    {
        foreach ($this->em->getRepository(Product::class)->findAll() as $produit) {
            self::assertGreaterThanOrEqual(0, $produit->getStock(), \sprintf('Stock négatif pour « %s ».', $produit->getName()));
        }

        $alesis = $this->em->getRepository(Product::class)->findOneBy(['name' => 'Kit électronique Alesis Nitro Max']);
        self::assertSame(9, $alesis->getStock(), '10 en stock, 1 vendu dans la commande payée.');
        $tambourin = $this->em->getRepository(Product::class)->findOneBy(['name' => 'Tambourin Meinl 10"']);
        self::assertSame(15, $tambourin->getStock(), 'Commande annulée : stock intact.');
    }
}
