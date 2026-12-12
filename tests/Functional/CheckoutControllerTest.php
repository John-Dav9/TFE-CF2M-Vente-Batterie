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
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CheckoutControllerTest extends WebTestCase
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

    private function produit(string $nom = 'Ride Zildjian K', int $prix = 1999, int $stock = 20): Product
    {
        return ProductFactory::createOne(['name' => $nom, 'priceInCents' => $prix, 'stock' => $stock, 'isActive' => true]);
    }

    private function connecter(): User
    {
        $user = UserFactory::createOne(['firstName' => 'Claire', 'lastName' => 'Martin']);
        $this->client->loginUser($user);

        return $user;
    }

    private function ajouterAuPanier(Product $produit, int $quantite = 1): void
    {
        $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client)
            ->set('quantity', $quantite)
            ->call('add');
    }

    private function nombreDeCommandes(): int
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Order::class)->count([]);
    }

    /**
     * Soumet le formulaire d'adresse avec l'en-tête Origin same-origin (jeton CSRF stateless valide).
     *
     * @param array<string, string> $surcharge
     */
    private function soumettre(Crawler $page, array $surcharge = []): Crawler
    {
        $valeurs = $surcharge + [
            'checkout_address[recipient]' => 'Claire Martin',
            'checkout_address[line1]' => '12 rue de la Paix',
            'checkout_address[postalCode]' => '1000',
            'checkout_address[city]' => 'Bruxelles',
            'checkout_address[country]' => 'BE',
        ];
        $formulaire = $page->selectButton('Valider la commande')->form($valeurs);

        return $this->client->submit($formulaire, [], ['HTTP_ORIGIN' => 'http://localhost']);
    }

    public function testAnonymeEstRedirigeVersLaConnexion(): void
    {
        $this->client->request('GET', '/commande');

        self::assertResponseRedirects('/connexion');
    }

    public function testPanierVideRedirigeVersLePanierAvecMessage(): void
    {
        $this->connecter();

        $this->client->request('GET', '/commande');

        self::assertResponseRedirects('/panier', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Votre panier est vide');
    }

    public function testAffichageDuRecapitulatifEtDuFormulaire(): void
    {
        $this->connecter();
        $this->ajouterAuPanier($this->produit('Ride Zildjian K', 1999), 3);

        $this->client->request('GET', '/commande');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.order-lines', 'Ride Zildjian K');
        self::assertSelectorTextContains('.cart-subtotal', '59,97');
        self::assertInputValueSame('checkout_address[recipient]', 'Claire Martin');
        self::assertSelectorExists('select[name="checkout_address[country]"]');
        self::assertSelectorTextContains('select[name="checkout_address[country]"]', 'Belgique');
        self::assertSelectorTextNotContains('select[name="checkout_address[country]"]', 'Allemagne');
    }

    public function testCommandePasseeRedirigeVersLaPageDePaiementSimule(): void
    {
        $user = $this->connecter();
        $this->ajouterAuPanier($this->produit('Ride Zildjian K', 1999), 3);
        $page = $this->client->request('GET', '/commande');

        $this->soumettre($page);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $commande = $em->getRepository(Order::class)->findOneBy(['customer' => $user]);
        self::assertNotNull($commande, 'Une commande est créée.');
        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertSame(5997, $commande->getTotalInCents());
        self::assertResponseRedirects('/paiement/simulation/'.$commande->getId(), 303);

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.flash', 'enregistrée, en attente de paiement');
        self::assertSelectorTextContains('main', $commande->getReference());
        self::assertSelectorTextContains('main', '59,97');

        $this->client->request('GET', '/panier');
        self::assertSelectorTextContains('main', 'Votre panier est vide', 'Le panier est vidé après la commande.');
    }

    public function testFormulaireInvalideReaffichageAvec422EtErreurs(): void
    {
        $this->connecter();
        $this->ajouterAuPanier($this->produit());
        $page = $this->client->request('GET', '/commande');

        $this->soumettre($page, ['checkout_address[line1]' => '', 'checkout_address[postalCode]' => '75002']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Veuillez saisir l\'adresse.');
        self::assertSelectorTextContains('main', 'Code postal invalide pour ce pays (Belgique).');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testPaysHorsListeRefuse(): void
    {
        $this->connecter();
        $this->ajouterAuPanier($this->produit());
        $page = $this->client->request('GET', '/commande');

        $formulaire = $page->selectButton('Valider la commande')->form([
            'checkout_address[recipient]' => 'Claire Martin',
            'checkout_address[line1]' => 'Strasse 1',
            'checkout_address[postalCode]' => '10115',
            'checkout_address[city]' => 'Berlin',
        ]);
        // Valeur absente de la liste : la validation du champ la refuse côté serveur (contournement du navigateur).
        $valeurs = $formulaire->getPhpValues();
        $valeurs['checkout_address']['country'] = 'DE';
        $this->client->request('POST', '/commande', $valeurs, [], ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testSoumissionSansJetonCsrfValideEstRefusee(): void
    {
        $this->connecter();
        $this->ajouterAuPanier($this->produit());
        $page = $this->client->request('GET', '/commande');
        $formulaire = $page->selectButton('Valider la commande')->form([
            'checkout_address[recipient]' => 'Claire Martin',
            'checkout_address[line1]' => '12 rue de la Paix',
            'checkout_address[postalCode]' => '1000',
            'checkout_address[city]' => 'Bruxelles',
            'checkout_address[country]' => 'BE',
            'checkout_address[_token]' => 'jeton-falsifie',
        ]);

        // Origine étrangère + jeton falsifié (le navigateur de test enverrait sinon un Referer same-origin).
        $this->client->submit($formulaire, [], ['HTTP_ORIGIN' => 'http://evil.example']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->nombreDeCommandes(), 'Sans jeton CSRF valide, aucune commande.');
    }

    public function testPanierModifieEntreAffichageEtValidationRedirigeAvecMessage(): void
    {
        $this->connecter();
        $produit = $this->produit('Ride', 1999);
        $this->ajouterAuPanier($produit, 1);
        $page = $this->client->request('GET', '/commande');

        $this->ajouterAuPanier($produit, 1); // autre onglet
        $this->soumettre($page);

        self::assertResponseRedirects('/commande', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Votre panier a changé');
        self::assertSelectorTextContains('.cart-subtotal', '39,98', 'Le récapitulatif affiche le panier à jour.');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testDoubleSoumissionNeCreeQUneSeuleCommande(): void
    {
        $user = $this->connecter();
        $this->ajouterAuPanier($this->produit());
        $page = $this->client->request('GET', '/commande');

        $this->soumettre($page);
        $premiere = $this->client->getResponse()->headers->get('Location');
        $this->soumettre($page); // même formulaire renvoyé (double clic)

        self::assertSame(1, $this->nombreDeCommandes(), 'Une seule commande malgré la double soumission.');
        self::assertStringContainsString('/paiement/simulation/', (string) $premiere, 'La première soumission mène à la page de paiement.');
        self::assertResponseRedirects($premiere, 303, 'La seconde soumission renvoie vers la même page de paiement.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'est déjà enregistrée');
        self::assertNotNull($user);
    }

    public function testSoumissionSurPanierVideSansCommandeRecenteRedirigeVersLePanier(): void
    {
        $this->connecter();
        $this->ajouterAuPanier($this->produit());
        $page = $this->client->request('GET', '/commande');
        $this->client->request('GET', '/panier');
        $this->createLiveComponent('CartLiveComponent', [], $this->client)->call('clear');

        $this->soumettre($page);

        self::assertResponseRedirects('/panier', 303);
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testCommandeRecentePasserParUnAutreClientNEstPasRedirigee(): void
    {
        $this->connecter();
        OrderFactory::createOne(['customer' => UserFactory::createOne()]);
        $this->client->request('POST', '/commande', [], [], ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseRedirects('/panier', 303, 'La commande d\'un autre client ne doit pas servir de redirection.');
    }

    public function testLePanierAfficheLeLienCommander(): void
    {
        $this->ajouterAuPanier($this->produit());

        $this->client->request('GET', '/panier');

        self::assertSelectorExists('a.btn--primary[href="/commande"]');
    }
}
