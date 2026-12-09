<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\ValueObject\ShippingAddress;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;

final class OrderTest extends TestCase
{
    private function creerCommande(): Order
    {
        return new Order(new User('client@example.com', 'Jeanne', 'Dupont'));
    }

    private function creerProduit(string $nom, int $prix, int $stock = 10): Product
    {
        $categorie = (new Category('Rides'))->setParent(new Category('Cymbales'));

        return (new Product($nom, $categorie, $prix))->initializeStock($stock);
    }

    private function adresse(): ShippingAddress
    {
        return new ShippingAddress('Jeanne Dupont', '12 rue des Tambours', null, '1000', 'Bruxelles', 'be', '+32 2 123 45 67');
    }

    public function testStatutInitialEstPanier(): void
    {
        self::assertSame(OrderStatus::Cart, $this->creerCommande()->getStatus());
    }

    public function testUuidV7(): void
    {
        self::assertInstanceOf(UuidV7::class, $this->creerCommande()->getId());
    }

    public function testReferenceConforme(): void
    {
        self::assertMatchesRegularExpression('/^CMD-\d{8}-[0-9A-HJKMNP-TV-Z]{6}$/', $this->creerCommande()->getReference());
    }

    public function testAddProductCalculeLeTotalEnCentimes(): void
    {
        $commande = $this->creerCommande();
        $commande->addProduct($this->creerProduit('Ride', 45099), 2);
        $commande->addProduct($this->creerProduit('Baguettes', 1999), 3);

        self::assertCount(2, $commande->getItems());
        self::assertSame(2 * 45099 + 3 * 1999, $commande->getTotalInCents(), 'Total = somme des lignes, en centimes entiers.');
    }

    public function testAddProductHorsPanierLeveLogicException(): void
    {
        $commande = $this->creerCommande();
        $commande->setMarking(OrderStatus::PendingPayment);

        $this->expectException(\LogicException::class);
        $commande->addProduct($this->creerProduit('Ride', 45000), 1);
    }

    public function testSetShippingAddressEnPanier(): void
    {
        $commande = $this->creerCommande();
        $commande->setShippingAddress($this->adresse());

        self::assertTrue($commande->hasShippingAddress());
    }

    public function testSetShippingAddressHorsPanierLeveLogicException(): void
    {
        $commande = $this->creerCommande();
        $commande->setMarking(OrderStatus::Paid);

        $this->expectException(\LogicException::class);
        $commande->setShippingAddress($this->adresse());
    }

    public function testGetShippingAddressNullTantQueRienNEstSaisi(): void
    {
        self::assertNull($this->creerCommande()->getShippingAddress());
    }

    public function testGetShippingAddressRenvoieLAdresseEnregistree(): void
    {
        $commande = $this->creerCommande();
        $adresse = $this->adresse();
        $commande->setShippingAddress($adresse);

        self::assertEquals($adresse, $commande->getShippingAddress());
    }

    public function testAucunSetStatusPublic(): void
    {
        self::assertFalse(method_exists(Order::class, 'setStatus'), 'Le statut ne doit changer que par le workflow.');
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsNonPayes(): iterable
    {
        yield 'panier' => [OrderStatus::Cart];
        yield 'en attente de paiement' => [OrderStatus::PendingPayment];
        yield 'annulée' => [OrderStatus::Cancelled];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('statutsNonPayes')]
    public function testMarkPaidAtRefuseUneCommandeNonPayee(OrderStatus $statut): void
    {
        $commande = $this->creerCommande();
        $commande->setMarking($statut);

        try {
            $commande->markPaidAt(new \DateTimeImmutable('2026-12-09 10:00:00'));
            self::fail('LogicException attendue.');
        } catch (\LogicException $e) {
            self::assertStringContainsString($commande->getReference(), $e->getMessage());
            self::assertStringContainsString($statut->value, $e->getMessage());
        }
        self::assertNull($commande->getPaidAt(), 'La date de paiement n\'est pas posée.');
    }

    public function testMarkPaidAtAccepteUneCommandePayee(): void
    {
        $commande = $this->creerCommande();
        $commande->setMarking(OrderStatus::Paid);
        $date = new \DateTimeImmutable('2026-12-09 10:00:00');

        $commande->markPaidAt($date);

        self::assertSame($date, $commande->getPaidAt());
    }
}
