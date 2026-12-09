<?php

declare(strict_types=1);

namespace App\Tests\Integration\Twig\Components;

use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CartCounterComponentTest extends KernelTestCase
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

    public function testCompteurAZeroPourUnPanierVide(): void
    {
        $rendu = $this->createLiveComponent('CartCounterComponent', [], $this->client)->render();

        self::assertSame('0', trim($rendu->crawler()->filter('.cart-counter__badge')->text()));
        self::assertStringContainsString('/panier', $rendu->crawler()->filter('a.cart-counter')->attr('href') ?? '');
    }

    public function testCompteurMisAJourDansLaMemeSession(): void
    {
        $produit = ProductFactory::createOne(['stock' => 20, 'isActive' => true]);
        self::assertSame('0', trim($this->createLiveComponent('CartCounterComponent', [], $this->client)->render()->crawler()->filter('.cart-counter__badge')->text()));

        $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client)->set('quantity', 3)->call('add');

        // Même client de test, donc même session : un nouveau rendu du compteur reflète le panier.
        $rendu = $this->createLiveComponent('CartCounterComponent', [], $this->client)->render();
        self::assertSame('3', trim($rendu->crawler()->filter('.cart-counter__badge')->text()), 'Le compteur reflète la session.');
        self::assertStringContainsString('3 articles', $rendu->crawler()->filter('.cart-counter__badge')->attr('aria-label') ?? '');
    }

    public function testEcouteDeCartUpdatedProvoqueUnNouveauRenduSansErreur(): void
    {
        $compteur = $this->createLiveComponent('CartCounterComponent', [], $this->client);
        $compteur->render();

        $compteur->emit('cart:updated');

        self::assertSame(200, $compteur->response()->getStatusCode());
        self::assertSame('0', trim($compteur->render()->crawler()->filter('.cart-counter__badge')->text()));
    }
}
