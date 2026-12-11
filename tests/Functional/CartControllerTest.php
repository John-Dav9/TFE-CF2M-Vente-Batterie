<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Product;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CartControllerTest extends WebTestCase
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

    private function ajouterAuPanier(Product $produit, int $quantite = 1): void
    {
        $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client)
            ->set('quantity', $quantite)
            ->call('add');
    }

    public function testPanierAnonymeVide(): void
    {
        $this->client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Votre panier est vide.');
        self::assertSelectorNotExists('.cart-table');
    }

    public function testPanierApresAjoutAfficheProduitEtSousTotal(): void
    {
        $this->ajouterAuPanier($this->produit('Ride Zildjian K', 1999), 3);

        $this->client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cart-table tbody', 'Ride Zildjian K');
        self::assertSelectorTextContains('.cart-table tbody', '59,97');
        self::assertSelectorTextContains('.cart-subtotal', '59,97');
        self::assertSelectorTextContains('.cart-subtotal', '3 articles');
    }

    public function testCompteurDEnTeteReflecteLePanier(): void
    {
        $this->ajouterAuPanier($this->produit(), 2);
        self::assertGreaterThan(0, \count($this->client->getCookieJar()->all()), 'Un ajout au panier démarre bien une session (témoin du test sans cookie).');

        $this->client->request('GET', '/panier');

        self::assertSelectorTextContains('.cart-counter__badge', '2');
    }

    public function testProduitDesactiveEntreTempsLigneAbsenteEtNotice(): void
    {
        $garde = $this->produit('Produit gardé');
        $desactive = $this->produit('Produit retiré');
        $this->ajouterAuPanier($garde);
        $this->ajouterAuPanier($desactive);

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->find(Product::class, $desactive->getId())->setIsActive(false);
        $em->flush();

        $this->client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cart-table tbody', 'Produit gardé');
        self::assertSelectorTextNotContains('.cart-table tbody', 'Produit retiré');
        self::assertSelectorTextContains('main', "n'est plus disponible");
    }

    public function testFicheProduitContientLeComposantDAjout(): void
    {
        $produit = $this->produit();

        $this->client->request('GET', '/produit/'.$produit->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.cart-slot [data-live-name-value="AddToCartButtonComponent"]');
        self::assertSelectorExists('.cart-slot button[type="submit"]');
    }

    public function testPageCatalogueSansPanierNePoseAucunCookieDeSession(): void
    {
        $this->produit();

        foreach (['/', '/catalogue', '/panier'] as $uri) {
            $this->client->request('GET', $uri);

            self::assertResponseIsSuccessful();
            self::assertCount(0, $this->client->getResponse()->headers->getCookies(), "Aucun cookie ne doit être posé sur $uri pour un visiteur sans panier.");
            self::assertCount(0, $this->client->getCookieJar()->all(), "Le client ne doit détenir aucun cookie après $uri.");
        }
    }

    public function testPanierConserveApresConnexion(): void
    {
        $produit = $this->produit('Caisse claire', 2500);
        UserFactory::createOne(['email' => 'claire@test.local', 'password' => 'Mot-De-Passe-Connu-2026!']);
        $this->ajouterAuPanier($produit, 2);

        $this->postWithCsrf($this->client, '/connexion', [
            '_username' => 'claire@test.local',
            '_password' => 'Mot-De-Passe-Connu-2026!',
        ], ['REMOTE_ADDR' => '10.'.random_int(1, 254).'.'.random_int(1, 254).'.'.random_int(1, 254)]);
        self::assertResponseRedirects('/');

        $this->client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cart-table tbody', 'Caisse claire');
        self::assertSelectorTextContains('.cart-subtotal', '50,00');
    }
}
