<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderControllerTest extends WebTestCase
{
    use CsrfAwareTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function connecter(): User
    {
        $user = UserFactory::createOne(['firstName' => 'Claire', 'lastName' => 'Martin']);
        $this->client->loginUser($user);

        return $user;
    }

    private function statutEnBase(Order $commande): OrderStatus
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Order::class, $commande->getId())->getStatus();
    }

    /**
     * Annulation avec jeton valide (champ « _token » du formulaire du détail + Origin same-origin).
     */
    private function annuler(Order $commande, bool $jetonValide = true): void
    {
        $this->client->request(
            'POST',
            '/compte/commandes/'.$commande->getId().'/annuler',
            ['_token' => $jetonValide ? 'csrf-token' : 'jeton-falsifie'],
            [],
            $jetonValide ? ['HTTP_ORIGIN' => 'http://localhost'] : [],
        );
    }

    public function testMesCommandesAnonymeRedirigeVersLaConnexion(): void
    {
        $this->client->request('GET', '/compte/commandes');

        self::assertResponseRedirects('/connexion');
    }

    public function testMesCommandesListeSeulementCellesDuClient(): void
    {
        $user = $this->connecter();
        $mienne = OrderFactory::createOne(['customer' => $user]);
        $autre = OrderFactory::createOne(['customer' => UserFactory::createOne()]);

        $this->client->request('GET', '/compte/commandes');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', $mienne->getReference());
        self::assertSelectorTextNotContains('main', $autre->getReference());
    }

    public function testMesCommandesSansCommande(): void
    {
        $this->connecter();

        $this->client->request('GET', '/compte/commandes');

        self::assertResponseIsSuccessful();
    }

    public function testDetailAfficheLignesFigeesTotalAdresseEtStatut(): void
    {
        $user = $this->connecter();
        $produit = ProductFactory::createOne(['name' => 'Ride Zildjian K', 'priceInCents' => 1999, 'stock' => 10]);
        $commande = OrderFactory::createOne(['customer' => $user, 'lines' => [[$produit, 3]], 'country' => 'NL']);

        // Le produit change après l'achat : la page doit afficher le snapshot.
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->find(Product::class, $produit->getId())->setName('Autre nom')->setPriceInCents(99999);
        $em->flush();

        $this->client->request('GET', '/compte/commandes/'.$commande->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $commande->getReference());
        self::assertSelectorTextContains('.cart-table', 'Ride Zildjian K');
        self::assertSelectorTextNotContains('.cart-table', 'Autre nom');
        self::assertSelectorTextContains('.cart-table', '19,99');
        self::assertSelectorTextContains('.cart-subtotal', '59,97');
        self::assertSelectorTextContains('.status', 'En attente de paiement');
        self::assertSelectorTextContains('.address', 'Pays-Bas');
        self::assertSelectorExists('form[action$="/annuler"]');
    }

    public function testCommandeDUnAutreClientRepond404(): void
    {
        $this->connecter();
        $autre = OrderFactory::createOne(['customer' => UserFactory::createOne()]);

        $this->client->request('GET', '/compte/commandes/'.$autre->getId());

        self::assertResponseStatusCodeSame(404);
    }

    public function testCommandeInexistanteRepond404(): void
    {
        $this->connecter();

        $this->client->request('GET', '/compte/commandes/019b0000-0000-7000-8000-000000000000');

        self::assertResponseStatusCodeSame(404);
    }

    public function testIdentifiantNonUuidRepond404(): void
    {
        $this->connecter();

        $this->client->request('GET', '/compte/commandes/abc');

        self::assertResponseStatusCodeSame(404);
    }

    public function testDetailAnonymeRedirigeVersLaConnexion(): void
    {
        $commande = OrderFactory::createOne();

        $this->client->request('GET', '/compte/commandes/'.$commande->getId());

        self::assertResponseRedirects('/connexion');
    }

    public function testAnnulationReussie(): void
    {
        $user = $this->connecter();
        $commande = OrderFactory::createOne(['customer' => $user]);

        $this->annuler($commande);

        self::assertResponseRedirects('/compte/commandes/'.$commande->getId(), 303);
        self::assertSame(OrderStatus::Cancelled, $this->statutEnBase($commande));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'a été annulée');
        self::assertSelectorTextContains('.status', 'Annulée');
        self::assertSelectorNotExists('form[action$="/annuler"]', 'Plus de bouton d\'annulation une fois annulée.');
    }

    public function testAnnulationAvecJetonCsrfInvalideRepond403(): void
    {
        $user = $this->connecter();
        $commande = OrderFactory::createOne(['customer' => $user]);

        $this->annuler($commande, jetonValide: false);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande), 'Sans jeton valide, la commande n\'est pas annulée.');
    }

    public function testAnnulationDepuisUneOrigineEtrangereRepond403(): void
    {
        $user = $this->connecter();
        $commande = OrderFactory::createOne(['customer' => $user]);

        $this->client->request('POST', '/compte/commandes/'.$commande->getId().'/annuler', ['_token' => 'csrf-token'], [], ['HTTP_ORIGIN' => 'http://evil.example']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande));
    }

    public function testAnnulationDeLaCommandeDUnAutreClientRepond404(): void
    {
        $this->connecter();
        $autre = OrderFactory::createOne(['customer' => UserFactory::createOne()]);

        $this->annuler($autre);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($autre));
    }

    public function testAnnulationDUneCommandePayeeAfficheUnMessageEtNeChangeRien(): void
    {
        $user = $this->connecter();
        $commande = OrderFactory::createOne(['customer' => $user, 'status' => OrderStatus::Paid]);

        $this->annuler($commande);

        self::assertResponseRedirects('/compte/commandes/'.$commande->getId(), 303);
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'ne peut plus être annulée');
    }

    public function testAnnulationEnGetEstRefusee(): void
    {
        $user = $this->connecter();
        $commande = OrderFactory::createOne(['customer' => $user]);

        $this->client->request('GET', '/compte/commandes/'.$commande->getId().'/annuler');

        self::assertResponseStatusCodeSame(405);
    }

    public function testPageCompteListeLesDernieresCommandes(): void
    {
        $user = $this->connecter();
        $commande = OrderFactory::createOne(['customer' => $user]);
        $autre = OrderFactory::createOne(['customer' => UserFactory::createOne()]);

        $this->client->request('GET', '/compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', $commande->getReference());
        self::assertSelectorTextNotContains('main', $autre->getReference());
    }
}
