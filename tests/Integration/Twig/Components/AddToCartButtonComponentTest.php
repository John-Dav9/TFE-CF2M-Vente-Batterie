<?php

declare(strict_types=1);

namespace App\Tests\Integration\Twig\Components;

use App\Entity\Product;
use App\Factory\ProductFactory;
use App\Twig\Components\AddToCartButtonComponent;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AddToCartButtonComponentTest extends KernelTestCase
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

    private function produit(int $stock = 20, bool $actif = true): Product
    {
        return ProductFactory::createOne(['stock' => $stock, 'isActive' => $actif, 'priceInCents' => 1999]);
    }

    public function testRenduAvecBoutonActifEtSelecteurPlafonne(): void
    {
        $produit = $this->produit(4);

        $rendu = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client)->render();

        self::assertCount(1, $rendu->crawler()->filter('button[type="submit"]:not([disabled])'), 'Le bouton d\'ajout est actif.');
        self::assertCount(4, $rendu->crawler()->filter('select option'), 'Le sélecteur va de 1 au stock (4).');
    }

    public function testSelecteurPlafonneADix(): void
    {
        $rendu = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $this->produit(50)], $this->client)->render();

        self::assertCount(10, $rendu->crawler()->filter('select option'));
    }

    public function testActionAddAjouteEtEmetCartUpdated(): void
    {
        $produit = $this->produit();
        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client);

        $composant->set('quantity', 3)->call('add');

        $this->assertComponentEmitEvent($composant, 'cart:updated');
        self::assertStringContainsString('Produit ajouté au panier.', (string) $composant->render());
    }

    public function testApresAjoutLaQuantiteRedevientUn(): void
    {
        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $this->produit()], $this->client);

        $composant->set('quantity', 5)->call('add');

        $etat = $composant->component();
        self::assertInstanceOf(AddToCartButtonComponent::class, $etat);
        self::assertSame(1, $etat->quantity);
        self::assertStringContainsString('value="1" selected', preg_replace('/\s+/', ' ', (string) $composant->render()) ?? '');
    }

    public function testRuptureBoutonDesactiveEtActionSansErreur500(): void
    {
        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $this->produit(0)], $this->client);

        $rendu = $composant->render();
        self::assertCount(1, $rendu->crawler()->filter('button[disabled]'), 'Le bouton est désactivé en rupture.');
        self::assertCount(0, $rendu->crawler()->filter('select'), 'Le sélecteur est masqué en rupture.');

        $composant->call('add');

        self::assertSame(200, $composant->response()->getStatusCode(), 'Aucune erreur 500 en rupture.');
        self::assertStringContainsString('rupture de stock', (string) $composant->render());
    }

    public function testProduitDesactiveEntreTempsAfficheUnMessage(): void
    {
        $produit = $this->produit();
        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client);
        $composant->render();

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->find(Product::class, $produit->getId())->setIsActive(false);
        $em->flush();
        $composant->call('add');

        self::assertSame(200, $composant->response()->getStatusCode());
        self::assertStringContainsString("n'existe pas ou n'est plus proposé", html_entity_decode((string) $composant->render()));
        $this->assertComponentNotEmitEvent($composant, 'cart:updated');
    }

    public function testDepassementDuPlafondAffichePlafonnement(): void
    {
        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $this->produit(3)], $this->client);

        $composant->set('quantity', 3)->call('add');
        $composant->set('quantity', 2)->call('add');

        self::assertStringContainsString('Quantité limitée à 3', (string) $composant->render());
    }
}
