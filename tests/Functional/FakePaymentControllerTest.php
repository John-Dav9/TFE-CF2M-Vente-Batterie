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
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class FakePaymentControllerTest extends WebTestCase
{
    use CsrfAwareTrait;
    use Factories;
    use InteractsWithLiveComponents;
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

    /** Commande en attente de paiement (20,00 € x 2 = 40,00 €) pour le client donné. */
    private function commandeEnAttente(User $client, ?Product $produit = null): Order
    {
        $produit ??= ProductFactory::createOne(['name' => 'Ride Zildjian K', 'priceInCents' => 2000, 'stock' => 10]);

        return OrderFactory::createOne(['customer' => $client, 'lines' => [[$produit, 2]]]);
    }

    private function statutEnBase(Order $commande): OrderStatus
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Order::class, $commande->getId())->getStatus();
    }

    private function stockEnBase(Product $produit): int
    {
        return (int) self::getContainer()->get(Connection::class)->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
    }

    private function urlSimulation(Order $commande, ?string $issue = null): string
    {
        return '/paiement/simulation/'.$commande->getId().(null === $issue ? '' : '/'.$issue);
    }

    public function testCheckoutRedirigeVersLaPageDeSimulation(): void
    {
        $this->connecter();
        $produit = ProductFactory::createOne(['priceInCents' => 1999, 'stock' => 20, 'isActive' => true]);
        $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client)->set('quantity', 2)->call('add');
        $page = $this->client->request('GET', '/commande');

        $formulaire = $page->selectButton('Valider la commande')->form([
            'checkout_address[recipient]' => 'Claire Martin',
            'checkout_address[line1]' => '12 rue de la Paix',
            'checkout_address[postalCode]' => '1000',
            'checkout_address[city]' => 'Bruxelles',
            'checkout_address[country]' => 'BE',
        ]);
        $this->client->submit($formulaire, [], ['HTTP_ORIGIN' => 'http://localhost']);

        $commande = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->findOneBy([]);
        self::assertResponseRedirects($this->urlSimulation($commande), 303);
    }

    public function testPageDeSimulationAfficheBandeauMontantEtTroisBoutons(): void
    {
        $user = $this->connecter();
        $commande = $this->commandeEnAttente($user);

        $this->client->request('GET', $this->urlSimulation($commande));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.gateway__banner', 'Mode simulation : aucun paiement réel');
        self::assertSelectorTextContains('.gateway__ref', $commande->getReference());
        self::assertSelectorTextContains('.gateway__amount', '40,00');
        self::assertSelectorCount(3, '.gateway__actions button[type="submit"]');
        self::assertSelectorTextContains('.gateway__btn--success', 'Simuler succès');
        self::assertSelectorTextContains('.gateway__btn--failure', 'Simuler échec');
        self::assertSelectorTextContains('.gateway__actions', 'Simuler abandon');
        self::assertSelectorExists('button[formaction="'.$this->urlSimulation($commande, 'succes').'"]');
        self::assertSelectorExists('button[formaction="'.$this->urlSimulation($commande, 'echec').'"]');
        self::assertSelectorExists('button[formaction="'.$this->urlSimulation($commande, 'abandon').'"]');
    }

    public function testSuccesPayeLaCommandeDecrementeLeStockEtEnvoieUnEmail(): void
    {
        $user = $this->connecter();
        $produit = ProductFactory::createOne(['priceInCents' => 2000, 'stock' => 10]);
        $commande = $this->commandeEnAttente($user, $produit);

        $this->postWithCsrf($this->client, $this->urlSimulation($commande, 'succes'), ['_token' => 'csrf-token']);

        self::assertResponseRedirects('/compte/commandes/'.$commande->getId(), 303);
        self::assertEmailCount(1);
        self::assertEmailSubjectContains(self::getMailerMessage(), 'Confirmation de votre commande '.$commande->getReference());
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande));
        self::assertSame(8, $this->stockEnBase($produit));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Paiement accepté');
    }

    public function testEchecResteEnAttenteAvecFlashPuisNouvelEssaiPuisSucces(): void
    {
        $user = $this->connecter();
        $produit = ProductFactory::createOne(['priceInCents' => 2000, 'stock' => 10]);
        $commande = $this->commandeEnAttente($user, $produit);

        $this->postWithCsrf($this->client, $this->urlSimulation($commande, 'echec'), ['_token' => 'csrf-token']);

        self::assertResponseRedirects('/compte/commandes/'.$commande->getId(), 303);
        self::assertEmailCount(0);
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande));
        self::assertSame(10, $this->stockEnBase($produit));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Paiement refusé : fonds insuffisants');

        // Nouvel essai : la page de simulation est toujours disponible.
        $this->client->request('GET', $this->urlSimulation($commande));
        self::assertResponseIsSuccessful();
        $this->postWithCsrf($this->client, $this->urlSimulation($commande, 'succes'), ['_token' => 'csrf-token']);

        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande));
        self::assertSame(8, $this->stockEnBase($produit));
    }

    public function testAbandonAnnuleLaCommande(): void
    {
        $user = $this->connecter();
        $produit = ProductFactory::createOne(['priceInCents' => 2000, 'stock' => 10]);
        $commande = $this->commandeEnAttente($user, $produit);

        $this->postWithCsrf($this->client, $this->urlSimulation($commande, 'abandon'), ['_token' => 'csrf-token']);

        self::assertResponseRedirects('/compte/commandes/'.$commande->getId(), 303);
        self::assertSame(OrderStatus::Cancelled, $this->statutEnBase($commande));
        self::assertSame(10, $this->stockEnBase($produit));
        self::assertEmailCount(0);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Paiement abandonné');
    }

    public function testJetonCsrfInvalideRetourne403SansEffet(): void
    {
        $user = $this->connecter();
        $produit = ProductFactory::createOne(['priceInCents' => 2000, 'stock' => 10]);
        $commande = $this->commandeEnAttente($user, $produit);

        $this->postFromForeignOrigin($this->client, $this->urlSimulation($commande, 'succes'), ['_token' => 'jeton-falsifie']);
        self::assertResponseStatusCodeSame(403);

        $this->postWithoutValidCsrf($this->client, $this->urlSimulation($commande, 'abandon'), ['_token' => 'jeton-falsifie']);
        self::assertResponseStatusCodeSame(403);

        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande));
        self::assertSame(10, $this->stockEnBase($produit));
    }

    public function testCommandeDAutruiRetourne404EnGetEtEnPost(): void
    {
        $this->connecter();
        $produit = ProductFactory::createOne(['priceInCents' => 2000, 'stock' => 10]);
        $commande = $this->commandeEnAttente(UserFactory::createOne(), $produit);

        $this->client->request('GET', $this->urlSimulation($commande));
        self::assertResponseStatusCodeSame(404);

        foreach (['succes', 'echec', 'abandon'] as $issue) {
            $this->postWithCsrf($this->client, $this->urlSimulation($commande, $issue), ['_token' => 'csrf-token']);
            self::assertResponseStatusCodeSame(404, 'Issue « '.$issue.' » sur la commande d\'autrui.');
        }

        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande));
        self::assertSame(10, $this->stockEnBase($produit));
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsNonPayables(): iterable
    {
        yield 'payée' => [OrderStatus::Paid];
        yield 'annulée' => [OrderStatus::Cancelled];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('statutsNonPayables')]
    public function testPageDeSimulationRetourne404PourUneCommandeNonPayable(OrderStatus $statut): void
    {
        $user = $this->connecter();
        $commande = OrderFactory::createOne(['customer' => $user, 'status' => $statut]);

        $this->client->request('GET', $this->urlSimulation($commande));

        self::assertResponseStatusCodeSame(404);
    }

    public function testDoublePostSuccesNeDecrementeQuUneFois(): void
    {
        $user = $this->connecter();
        $produit = ProductFactory::createOne(['priceInCents' => 2000, 'stock' => 10]);
        $commande = $this->commandeEnAttente($user, $produit);

        $this->postWithCsrf($this->client, $this->urlSimulation($commande, 'succes'), ['_token' => 'csrf-token']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Paiement accepté');
        $this->postWithCsrf($this->client, $this->urlSimulation($commande, 'succes'), ['_token' => 'csrf-token']);

        self::assertResponseRedirects('/compte/commandes/'.$commande->getId(), 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'n\'est plus en attente de paiement');
        self::assertSame(8, $this->stockEnBase($produit), 'Un seul décrément malgré le double envoi.');
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande));
    }

    public function testProduitDesactiveAffichePaiementImpossibleEtLaisseLaCommandeEnAttente(): void
    {
        $user = $this->connecter();
        $produit = ProductFactory::createOne(['name' => 'Ride Zildjian K', 'priceInCents' => 2000, 'stock' => 10]);
        $commande = $this->commandeEnAttente($user, $produit);
        self::getContainer()->get(Connection::class)->executeStatement('UPDATE product SET is_active = 0 WHERE id = :id', ['id' => $produit->getId()->toBinary()]);

        $this->postWithCsrf($this->client, $this->urlSimulation($commande, 'succes'), ['_token' => 'csrf-token']);

        self::assertResponseRedirects('/compte/commandes/'.$commande->getId(), 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', '« Ride Zildjian K » n\'est plus disponible à la vente.');
        self::assertSelectorTextContains('.flash', 'reste en attente de paiement');
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande));
        self::assertSame(10, $this->stockEnBase($produit));
        self::assertEmailCount(0);
    }

    public function testIssueInvalideRetourne404(): void
    {
        $user = $this->connecter();
        $commande = $this->commandeEnAttente($user);

        $this->postWithCsrf($this->client, $this->urlSimulation($commande, 'inconnue'), ['_token' => 'csrf-token']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande));
    }

    public function testIdQuiNEstPasUnUuidRetourne404(): void
    {
        $this->connecter();

        $this->client->request('GET', '/paiement/simulation/pas-un-uuid');

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnonymeEstRedirigeVersLaConnexion(): void
    {
        $commande = $this->commandeEnAttente(UserFactory::createOne());

        $this->client->request('GET', $this->urlSimulation($commande));
        self::assertResponseRedirects('/connexion');

        $this->postWithCsrf($this->client, $this->urlSimulation($commande, 'succes'), ['_token' => 'csrf-token']);
        self::assertResponseRedirects('/connexion');
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande));
    }

    public function testBoutonPayerMaCommandeSeulementPourUneCommandeEnAttente(): void
    {
        $user = $this->connecter();
        $enAttente = $this->commandeEnAttente($user);
        $payee = OrderFactory::createOne(['customer' => $user, 'status' => OrderStatus::Paid]);
        $annulee = OrderFactory::createOne(['customer' => $user, 'status' => OrderStatus::Cancelled]);

        $this->client->request('GET', '/compte/commandes/'.$enAttente->getId());
        self::assertSelectorTextContains('main', 'Payer ma commande');
        self::assertSelectorExists('a[href="'.$this->urlSimulation($enAttente).'"]');

        foreach ([$payee, $annulee] as $commande) {
            $this->client->request('GET', '/compte/commandes/'.$commande->getId());
            self::assertResponseIsSuccessful();
            self::assertSelectorTextNotContains('main', 'Payer ma commande');
        }
    }
}
