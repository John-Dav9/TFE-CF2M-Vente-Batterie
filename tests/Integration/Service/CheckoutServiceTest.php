<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Exception\CheckoutException;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\CartService;
use App\Service\CheckoutService;
use App\ValueObject\ShippingAddress;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CheckoutServiceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::bootKernel();
        // Session factice : le panier vit dans la session de la requête courante.
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        self::getContainer()->get(RequestStack::class)->push($request);
    }

    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
    }

    private function checkout(): CheckoutService
    {
        return self::getContainer()->get(CheckoutService::class);
    }

    private function panier(): CartService
    {
        return self::getContainer()->get(CartService::class);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function produit(string $nom = 'Ride Zildjian K', int $prix = 1999, int $stock = 20): Product
    {
        return ProductFactory::createOne(['name' => $nom, 'priceInCents' => $prix, 'stock' => $stock, 'isActive' => true]);
    }

    private function adresse(string $pays = 'BE'): ShippingAddress
    {
        return new ShippingAddress('Claire Martin', '12 rue de la Paix', null, '1000', 'Bruxelles', $pays);
    }

    private function nombreDeCommandes(): int
    {
        $this->em()->clear();

        return $this->em()->getRepository(Order::class)->count([]);
    }

    public function testCommandeCreeeEnAttenteDePaiementAvecTotalExactEtPanierVide(): void
    {
        $client = UserFactory::createOne();
        $ride = $this->produit('Ride', 1999);
        $hihat = $this->produit('Hi-hat', 10);
        $this->panier()->add($ride->getId(), 3);
        $this->panier()->add($hihat->getId(), 2);
        $empreinte = $this->checkout()->currentCart()->fingerprint();

        $commande = $this->checkout()->placeOrder($client, $this->adresse(), $empreinte);

        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertSame(5997 + 20, $commande->getTotalInCents(), 'Total en centimes entiers : 3 x 1999 + 2 x 10.');
        self::assertIsInt($commande->getTotalInCents());
        self::assertCount(2, $commande->getItems());
        self::assertSame(0, $this->panier()->countItems(), 'Le panier est vidé une fois la commande validée.');

        $this->em()->clear();
        $relue = $this->em()->find(Order::class, $commande->getId());
        self::assertNotNull($relue, 'La commande est bien persistée.');
        self::assertSame(OrderStatus::PendingPayment, $relue->getStatus(), 'La base ne voit jamais l\'état « cart ».');
        self::assertSame('Bruxelles', $relue->getShippingAddress()?->city);
        self::assertTrue($client->getId()->equals($relue->getCustomer()->getId()));
    }

    public function testPrixEtNomFigesApresModificationDuProduit(): void
    {
        $client = UserFactory::createOne();
        $produit = $this->produit('Ride Zildjian K', 1999);
        $this->panier()->add($produit->getId(), 2);
        $commande = $this->checkout()->placeOrder($client, $this->adresse(), $this->checkout()->currentCart()->fingerprint());
        $idCommande = $commande->getId();

        $this->em()->clear();
        $produitCourant = $this->em()->find(Product::class, $produit->getId());
        $produitCourant->setName('Ride renommée')->setPriceInCents(9999);
        $this->em()->flush();
        $this->em()->clear();

        $relue = $this->em()->find(Order::class, $idCommande);
        $ligne = $relue->getItems()->first();
        self::assertNotFalse($ligne);
        self::assertSame('Ride Zildjian K', $ligne->getProductName(), 'Le nom du produit est figé dans la ligne.');
        self::assertSame(1999, $ligne->getUnitPriceInCents(), 'Le prix unitaire est figé dans la ligne.');
        self::assertSame(3998, $relue->getTotalInCents(), 'Le total de la commande ne bouge pas.');
    }

    public function testUtilisateurNonVerifieLeveEmailNotVerifiedSansCommandeNiViderLePanier(): void
    {
        $client = UserFactory::new()->unverified()->create();
        $this->panier()->add($this->produit()->getId(), 1);
        $empreinte = $this->checkout()->currentCart()->fingerprint();

        try {
            $this->checkout()->placeOrder($client, $this->adresse(), $empreinte);
            self::fail('CheckoutException attendue pour un email non vérifié.');
        } catch (CheckoutException $e) {
            self::assertSame(CheckoutException::EMAIL_NOT_VERIFIED, $e->getReason());
        }
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée.');
        self::assertSame(1, $this->panier()->countItems(), 'Le panier doit rester intact.');
    }

    public function testPanierVideLeveEmptyCart(): void
    {
        $client = UserFactory::createOne();

        try {
            $this->checkout()->placeOrder($client, $this->adresse(), 'peu-importe');
            self::fail('CheckoutException attendue.');
        } catch (CheckoutException $e) {
            self::assertSame(CheckoutException::EMPTY_CART, $e->getReason());
        }
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testEmpreinteDifferenteLeveCartChangedSansCommandeNiViderLePanier(): void
    {
        $client = UserFactory::createOne();
        $produit = $this->produit();
        $this->panier()->add($produit->getId(), 1);
        $empreinteAffichee = $this->checkout()->currentCart()->fingerprint();

        $this->panier()->add($produit->getId(), 1); // le client modifie son panier dans un autre onglet

        try {
            $this->checkout()->placeOrder($client, $this->adresse(), $empreinteAffichee);
            self::fail('CheckoutException attendue.');
        } catch (CheckoutException $e) {
            self::assertSame(CheckoutException::CART_CHANGED, $e->getReason());
        }
        self::assertSame(0, $this->nombreDeCommandes());
        self::assertSame(2, $this->panier()->countItems(), 'Le panier est conservé.');
    }

    public function testPrixModifieEntreAffichageEtValidationLeveCartChanged(): void
    {
        $client = UserFactory::createOne();
        $produit = $this->produit('Ride', 1999);
        $this->panier()->add($produit->getId(), 1);
        $empreinteAffichee = $this->checkout()->currentCart()->fingerprint();

        $this->em()->find(Product::class, $produit->getId())->setPriceInCents(2499);
        $this->em()->flush();
        $this->em()->clear();

        $this->expectException(CheckoutException::class);
        $this->expectExceptionMessage('Votre panier a changé');
        $this->checkout()->placeOrder($client, $this->adresse(), $empreinteAffichee);
    }

    public function testStockDevenuInsuffisantLeveCartChanged(): void
    {
        $client = UserFactory::createOne();
        $produit = $this->produit('Ride', 1000, 5);
        $this->panier()->add($produit->getId(), 4);
        $empreinteAffichee = $this->checkout()->currentCart()->fingerprint();

        $this->em()->find(Product::class, $produit->getId())->decreaseStock(3); // stock : 2 < 4 demandés
        $this->em()->flush();
        $this->em()->clear();

        try {
            $this->checkout()->placeOrder($client, $this->adresse(), $empreinteAffichee);
            self::fail('CheckoutException attendue.');
        } catch (CheckoutException $e) {
            self::assertSame(CheckoutException::CART_CHANGED, $e->getReason());
        }
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testProduitDesactiveLeveCartChanged(): void
    {
        $client = UserFactory::createOne();
        $garde = $this->produit('Gardé');
        $retire = $this->produit('Retiré');
        $this->panier()->add($garde->getId(), 1);
        $this->panier()->add($retire->getId(), 1);
        $empreinteAffichee = $this->checkout()->currentCart()->fingerprint();

        $this->em()->find(Product::class, $retire->getId())->setIsActive(false);
        $this->em()->flush();
        $this->em()->clear();

        try {
            $this->checkout()->placeOrder($client, $this->adresse(), $empreinteAffichee);
            self::fail('CheckoutException attendue.');
        } catch (CheckoutException $e) {
            self::assertSame(CheckoutException::CART_CHANGED, $e->getReason(), 'La notice de retrait doit empêcher la commande.');
        }
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testPaysHorsListeLeveBlockedSansFermerLEntityManager(): void
    {
        $client = UserFactory::createOne();
        $this->panier()->add($this->produit()->getId(), 1);
        $empreinte = $this->checkout()->currentCart()->fingerprint();

        try {
            $this->checkout()->placeOrder($client, $this->adresse('DE'), $empreinte);
            self::fail('CheckoutException attendue.');
        } catch (CheckoutException $e) {
            self::assertSame(CheckoutException::BLOCKED, $e->getReason());
            self::assertStringContainsString('Nous ne livrons pas dans ce pays.', $e->getMessage());
        }

        self::assertTrue($this->em()->isOpen(), 'L\'EntityManager reste ouvert : le refus survient avant la transaction.');
        self::assertSame(1, $this->panier()->countItems(), 'Le panier est conservé.');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testFindJustPlacedOrderDansLaFenetreDeCinqMinutes(): void
    {
        $client = UserFactory::createOne();
        $commande = OrderFactory::createOne(['customer' => $client]);

        Clock::set(new MockClock((new \DateTimeImmutable())->modify('+4 minutes')));
        $trouvee = $this->checkout()->findJustPlacedOrder($client);
        self::assertNotNull($trouvee);
        self::assertTrue($commande->getId()->equals($trouvee->getId()));

        Clock::set(new MockClock((new \DateTimeImmutable())->modify('+6 minutes')));
        self::assertNull($this->checkout()->findJustPlacedOrder($client), 'Au-delà de 5 minutes la commande n\'est plus « juste passée ».');
    }

    public function testFindJustPlacedOrderIgnoreLesCommandesNonEnAttenteEtCellesDesAutres(): void
    {
        $client = UserFactory::createOne();
        $autre = UserFactory::createOne();
        OrderFactory::createOne(['customer' => $client, 'status' => OrderStatus::Cancelled]);
        OrderFactory::createOne(['customer' => $client, 'status' => OrderStatus::Paid]);
        OrderFactory::createOne(['customer' => $autre]);

        self::assertNull($this->checkout()->findJustPlacedOrder($client));
    }
}
