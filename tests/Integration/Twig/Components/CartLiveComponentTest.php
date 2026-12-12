<?php

declare(strict_types=1);

namespace App\Tests\Integration\Twig\Components;

use App\Entity\Product;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CartLiveComponentTest extends KernelTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    /** Client unique par test : il conserve le cookie de session entre les composants (le conteneur est rebooté à chaque requête). */
    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->client = self::getContainer()->get('test.client');
    }

    private function produit(string $nom = 'Ride', int $prix = 1999, int $stock = 20): Product
    {
        return ProductFactory::createOne(['name' => $nom, 'priceInCents' => $prix, 'stock' => $stock, 'isActive' => true]);
    }

    private function ajouter(Product $produit, int $quantite): void
    {
        $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client)->set('quantity', $quantite)->call('add');
    }

    private function panier(): TestLiveComponent
    {
        return $this->createLiveComponent('CartLiveComponent', [], $this->client);
    }

    public function testPanierVide(): void
    {
        $rendu = $this->panier()->render();

        self::assertStringContainsString('Votre panier est vide.', (string) $rendu);
        self::assertCount(0, $rendu->crawler()->filter('.cart-table'));
    }

    public function testRenduLignesEtSousTotalEnCentimes(): void
    {
        $this->ajouter($this->produit('Ride', 1999), 3);
        $this->ajouter($this->produit('Hi-hat', 10), 2);

        $rendu = $this->panier()->render();

        self::assertCount(2, $rendu->crawler()->filter('.cart-table tbody tr'));
        self::assertStringContainsString('59,97', $rendu->crawler()->filter('.cart-table tbody tr')->first()->text(), 'Total de ligne 3 x 19,99 €.');
        self::assertStringContainsString('60,17', $rendu->crawler()->filter('.cart-subtotal')->text(), 'Sous-total 5997 + 20 centimes.');
        self::assertStringContainsString('5 articles', $rendu->crawler()->filter('.cart-subtotal')->text());
    }

    public function testIncrementEtDecrementEmettentCartUpdated(): void
    {
        $produit = $this->produit();
        $this->ajouter($produit, 2);
        $panier = $this->panier();

        $panier->call('increment', ['productId' => (string) $produit->getId()]);
        $this->assertComponentEmitEvent($panier, 'cart:updated');
        self::assertStringContainsString('3 articles', $panier->render()->crawler()->filter('.cart-subtotal')->text());

        $panier->call('decrement', ['productId' => (string) $produit->getId()]);
        $this->assertComponentEmitEvent($panier, 'cart:updated');
        self::assertStringContainsString('2 articles', $panier->render()->crawler()->filter('.cart-subtotal')->text());
    }

    public function testDecrementJusquaZeroRetireLaLigne(): void
    {
        $produit = $this->produit();
        $this->ajouter($produit, 1);
        $panier = $this->panier();

        $panier->call('decrement', ['productId' => (string) $produit->getId()]);

        self::assertStringContainsString('Votre panier est vide.', (string) $panier->render());
    }

    public function testIncrementAuPlafondAfficheUnMessage(): void
    {
        $produit = $this->produit('Ride', 1000, 3);
        $this->ajouter($produit, 3);
        $panier = $this->panier();

        $panier->call('increment', ['productId' => (string) $produit->getId()]);

        self::assertStringContainsString('Quantité limitée à 3', (string) $panier->render());
        self::assertStringContainsString('3 articles', $panier->render()->crawler()->filter('.cart-subtotal')->text());
    }

    public function testRemoveRetireLaLigne(): void
    {
        $garde = $this->produit('Garde');
        $retire = $this->produit('Retiré');
        $this->ajouter($garde, 1);
        $this->ajouter($retire, 1);
        $panier = $this->panier();

        $panier->call('remove', ['productId' => (string) $retire->getId()]);

        $this->assertComponentEmitEvent($panier, 'cart:updated');
        $rendu = (string) $panier->render();
        self::assertStringContainsString('Garde', $rendu);
        self::assertStringNotContainsString('Retiré', $rendu);
    }

    public function testClearVideLePanier(): void
    {
        $this->ajouter($this->produit(), 4);
        $panier = $this->panier();

        $panier->call('clear');

        $this->assertComponentEmitEvent($panier, 'cart:updated');
        self::assertStringContainsString('Votre panier est vide.', (string) $panier->render());
    }

    public function testProductIdInvalideAfficheUnMessageSansErreur(): void
    {
        $this->ajouter($this->produit(), 1);
        $panier = $this->panier();

        $panier->call('increment', ['productId' => 'pas-un-uuid']);

        self::assertSame(200, $panier->response()->getStatusCode());
        self::assertStringContainsString('Produit invalide.', (string) $panier->render());

        $panier->call('remove', ['productId' => 'pas-un-uuid']);
        self::assertSame(200, $panier->response()->getStatusCode(), 'remove avec un ID invalide est sans effet.');
    }

    public function testProduitDesactiveAfficheUneNoticeEtLigneAbsente(): void
    {
        $produit = $this->produit('Fantôme');
        $this->ajouter($produit, 2);
        $em = self::getContainer()->get('doctrine')->getManager();
        $em->find(Product::class, $produit->getId())->setIsActive(false);
        $em->flush();

        $rendu = $this->panier()->render();

        self::assertCount(0, $rendu->crawler()->filter('.cart-table'));
        self::assertStringContainsString('Votre panier est vide.', (string) $rendu);
        self::assertStringContainsString("n'est plus disponible", html_entity_decode((string) $rendu));
    }

    public function testLienCommanderPresentSeulementQuandLePanierNEstPasVide(): void
    {
        self::assertCount(0, $this->panier()->render()->crawler()->filter('a[href="/commande"]'), 'Pas de lien « Commander » pour un panier vide.');

        $this->ajouter($this->produit(), 1);
        $lien = $this->panier()->render()->crawler()->filter('a.btn--primary[href="/commande"]');

        self::assertCount(1, $lien);
        self::assertSame('Commander', trim($lien->text()));
    }

    public function testLienCommanderDisparaitQuandLePanierEstVide(): void
    {
        $produit = $this->produit();
        $this->ajouter($produit, 1);
        $panier = $this->panier();

        $panier->call('remove', ['productId' => (string) $produit->getId()]);

        self::assertCount(0, $panier->render()->crawler()->filter('a[href="/commande"]'));
    }
}
