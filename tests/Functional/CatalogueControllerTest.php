<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Category;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\UuidV7;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CatalogueControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function sousCategorie(string $nom = 'Rides', ?Category $racine = null): Category
    {
        return CategoryFactory::createOne(['name' => $nom, 'parent' => $racine ?? CategoryFactory::createOne(['name' => 'Cymbales '.$nom])]);
    }

    public function testAccueilAfficheNouveautesEtMenu(): void
    {
        $sous = $this->sousCategorie('Rides');
        ProductFactory::createOne(['category' => $sous, 'name' => 'Ride Zildjian K', 'priceInCents' => 1999]);

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.product-card h3', 'Ride Zildjian K');
        self::assertSelectorTextContains('.product-card .price', '19,99');
        self::assertGreaterThan(0, $crawler->filter('.category-menu a')->count(), 'Le menu de catégories est présent.');
    }

    public function testAccueilSansProduit(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Aucun produit pour le moment');
    }

    public function testAccueilLimiteAHuitNouveautes(): void
    {
        ProductFactory::createMany(10, ['category' => $this->sousCategorie()]);

        $crawler = $this->client->request('GET', '/');

        self::assertCount(8, $crawler->filter('.product-card'));
    }

    public function testMenuListeRacinesEtSousCategories(): void
    {
        $racine = CategoryFactory::createOne(['name' => 'Cymbales']);
        $this->sousCategorie('Rides', $racine);

        $crawler = $this->client->request('GET', '/catalogue');

        $menu = $crawler->filter('.category-menu');
        self::assertStringContainsString('Cymbales', $menu->text());
        self::assertStringContainsString('Rides', $menu->text());
        self::assertGreaterThan(0, $menu->filter('a[href^="/catalogue/"]')->count());
    }

    public function testCatalogueAffichePremierePageDouzeProduits(): void
    {
        ProductFactory::createMany(25, ['category' => $this->sousCategorie()]);

        $crawler = $this->client->request('GET', '/catalogue');

        self::assertResponseIsSuccessful();
        self::assertCount(12, $crawler->filter('.product-card'));
        self::assertSelectorTextContains('.result-count', '25 produits');
        self::assertSelectorTextContains('.pagination', 'Page 1 sur 3');
        self::assertCount(1, $crawler->filter('.pagination a[rel="next"]'));
        self::assertCount(0, $crawler->filter('.pagination a[rel="prev"]'));
    }

    public function testLiensDePaginationConserventLaMarque(): void
    {
        ProductFactory::createMany(14, ['category' => $this->sousCategorie(), 'brand' => 'Zildjian']);

        $crawler = $this->client->request('GET', '/catalogue?brand=Zildjian');

        $suivant = $crawler->filter('.pagination a[rel="next"]');
        self::assertCount(1, $suivant);
        self::assertStringContainsString('page=2', $suivant->attr('href'));
        self::assertStringContainsString('brand=Zildjian', $suivant->attr('href'));

        $crawler = $this->client->request('GET', '/catalogue?page=2&brand=Zildjian');
        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('.product-card'));
        self::assertCount(1, $crawler->filter('.pagination a[rel="prev"]'));
        self::assertCount(0, $crawler->filter('.pagination a[rel="next"]'));
    }

    public function testPasDePaginationQuandUneSeulePage(): void
    {
        ProductFactory::createMany(3, ['category' => $this->sousCategorie()]);

        $crawler = $this->client->request('GET', '/catalogue');

        self::assertCount(0, $crawler->filter('.pagination'));
    }

    public function testFiltreParMarque(): void
    {
        $sous = $this->sousCategorie();
        ProductFactory::createOne(['category' => $sous, 'brand' => 'Zildjian', 'name' => 'Ride Z']);
        ProductFactory::createOne(['category' => $sous, 'brand' => 'Sabian', 'name' => 'Crash S']);

        $crawler = $this->client->request('GET', '/catalogue?brand=Zildjian');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.product-card'));
        self::assertSelectorTextContains('.product-card h3', 'Ride Z');
        self::assertSelectorTextContains('.filter-form', 'Sabian');
    }

    public function testMarqueVideEquivautAAucunFiltre(): void
    {
        ProductFactory::createMany(2, ['category' => $this->sousCategorie()]);

        $crawler = $this->client->request('GET', '/catalogue?brand=');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('.product-card'));
    }

    public function testMarqueDeCentUnCaracteresRenvoie400(): void
    {
        $this->client->request('GET', '/catalogue?brand='.str_repeat('a', 101));

        self::assertResponseStatusCodeSame(400);
    }

    public function testMarqueDeCentCaracteresAcceptee(): void
    {
        $this->client->request('GET', '/catalogue?brand='.str_repeat('a', 100));

        self::assertResponseIsSuccessful();
    }

    public function testPageZeroRenvoie400(): void
    {
        $this->client->request('GET', '/catalogue?page=0');

        self::assertResponseStatusCodeSame(400);
    }

    public function testPageNegativeRenvoie400(): void
    {
        $this->client->request('GET', '/catalogue?page=-2');

        self::assertResponseStatusCodeSame(400);
    }

    public function testPageNonNumeriqueRenvoie400(): void
    {
        $this->client->request('GET', '/catalogue?page=abc');

        self::assertResponseStatusCodeSame(400);
    }

    public function testPageAuDelaDeLaDerniereRenvoie200AvecMessage(): void
    {
        ProductFactory::createMany(3, ['category' => $this->sousCategorie()]);

        $this->client->request('GET', '/catalogue?page=99');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Aucun produit');
    }

    public function testCategorieRacineListeLesProduitsDesSousCategories(): void
    {
        $racine = CategoryFactory::createOne(['name' => 'Cymbales']);
        $rides = $this->sousCategorie('Rides', $racine);
        $crashs = $this->sousCategorie('Crashs', $racine);
        $autre = $this->sousCategorie('Peaux');
        ProductFactory::createOne(['category' => $rides]);
        ProductFactory::createOne(['category' => $crashs]);
        ProductFactory::createOne(['category' => $autre]);

        $crawler = $this->client->request('GET', '/catalogue/'.$racine->getSlug());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Cymbales');
        self::assertCount(2, $crawler->filter('.product-card'));
        self::assertCount(2, $crawler->filter('.category-tiles a'), 'Les sous-catégories sont proposées.');
    }

    public function testSousCategorieNeListeQueSesProduits(): void
    {
        $racine = CategoryFactory::createOne(['name' => 'Cymbales']);
        $rides = $this->sousCategorie('Rides', $racine);
        $crashs = $this->sousCategorie('Crashs', $racine);
        ProductFactory::createOne(['category' => $rides, 'name' => 'Ride unique']);
        ProductFactory::createOne(['category' => $crashs]);

        $crawler = $this->client->request('GET', '/catalogue/'.$rides->getSlug());

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.product-card'));
        self::assertSelectorTextContains('.breadcrumb', 'Cymbales');
    }

    public function testCategorieAvecFiltreMarqueEtPagination(): void
    {
        $sous = $this->sousCategorie('Rides');
        ProductFactory::createMany(13, ['category' => $sous, 'brand' => 'Sabian']);

        $crawler = $this->client->request('GET', '/catalogue/'.$sous->getSlug().'?brand=Sabian');

        $suivant = $crawler->filter('.pagination a[rel="next"]');
        self::assertCount(1, $suivant);
        self::assertStringStartsWith('/catalogue/'.$sous->getSlug(), $suivant->attr('href'));
    }

    public function testSlugInconnuRenvoie404(): void
    {
        $this->client->request('GET', '/catalogue/slug-inexistant');

        self::assertResponseStatusCodeSame(404);
    }

    public function testCategorieAvecPageInvalideRenvoie400(): void
    {
        $sous = $this->sousCategorie();

        $this->client->request('GET', '/catalogue/'.$sous->getSlug().'?page=0');

        self::assertResponseStatusCodeSame(400);
    }

    public function testFicheProduit(): void
    {
        $racine = CategoryFactory::createOne(['name' => 'Cymbales']);
        $sous = $this->sousCategorie('Rides', $racine);
        $produit = ProductFactory::createOne([
            'category' => $sous, 'name' => 'Ride Zildjian K', 'brand' => 'Zildjian',
            'priceInCents' => 100000, 'stock' => 5, 'description' => 'Une ride superbe.',
        ]);

        $this->client->request('GET', '/produit/'.$produit->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Ride Zildjian K');
        self::assertSelectorTextContains('.price-large', '1');
        self::assertSelectorTextContains('.price-large', ',00');
        self::assertSelectorTextContains('.product-detail-info', 'Zildjian');
        self::assertSelectorTextContains('.in-stock', 'En stock');
        self::assertSelectorTextContains('.description', 'Une ride superbe.');
        self::assertSelectorTextContains('.breadcrumb', 'Cymbales');
    }

    public function testPrixAfficheEnEurosAvecVirgule(): void
    {
        $produit = ProductFactory::createOne(['category' => $this->sousCategorie(), 'priceInCents' => 1999]);

        $this->client->request('GET', '/produit/'.$produit->getId()->toRfc4122());

        self::assertSelectorTextContains('.price-large', '19,99');
        self::assertSelectorTextContains('.price-large', '€');
    }

    public function testProduitSansImageAfficheLeVisuelDeRemplacement(): void
    {
        $produit = ProductFactory::createOne(['category' => $this->sousCategorie(), 'imageFilename' => null]);

        $crawler = $this->client->request('GET', '/produit/'.$produit->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.image-placeholder'));
        self::assertCount(0, $crawler->filter('.product-detail-image img'));
    }

    public function testProduitSansImageDansLaListe(): void
    {
        ProductFactory::createOne(['category' => $this->sousCategorie(), 'imageFilename' => null]);

        $crawler = $this->client->request('GET', '/catalogue');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.product-card .image-placeholder'));
    }

    public function testProduitRupturePorteIndisponible(): void
    {
        $produit = ProductFactory::createOne(['category' => $this->sousCategorie(), 'stock' => 0]);

        $this->client->request('GET', '/produit/'.$produit->getId()->toRfc4122());

        self::assertSelectorTextContains('.out-of-stock', 'Indisponible');
    }

    public function testProduitInactifRenvoie404(): void
    {
        $produit = ProductFactory::createOne(['category' => $this->sousCategorie(), 'isActive' => false]);

        $this->client->request('GET', '/produit/'.$produit->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testUuidInconnuRenvoie404(): void
    {
        $this->client->request('GET', '/produit/'.(new UuidV7())->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testIdentifiantNonUuidRenvoie404(): void
    {
        $this->client->request('GET', '/produit/pas-un-uuid');
        self::assertResponseStatusCodeSame(404);

        // 36 caractères valides pour la route mais UUID mal formé.
        $this->client->request('GET', '/produit/'.str_repeat('a', 36));
        self::assertResponseStatusCodeSame(404);
    }

    public function testRoutesSeulementEnGet(): void
    {
        $this->client->request('POST', '/catalogue');

        self::assertResponseStatusCodeSame(405);
    }
}
