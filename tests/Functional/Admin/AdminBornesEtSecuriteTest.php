<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Category;
use App\Entity\Product;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\FileFormField;

/**
 * Non-régression des correctifs de sécurité de l'étape 12 côté back-office :
 * contraintes d'image, bornes numériques et échappement des messages Flash.
 */
final class AdminBornesEtSecuriteTest extends AdminWebTestCase
{
    private string $dossierUpload;

    /** @var list<string> */
    private array $fichiersAvant = [];

    /** @var list<string> */
    private array $temporaires = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->sousCategorie = null;
        $this->dossierUpload = \dirname(__DIR__, 3).'/public/uploads/products';
        $this->fichiersAvant = $this->listerUploads();
    }

    protected function tearDown(): void
    {
        foreach (array_diff($this->listerUploads(), $this->fichiersAvant) as $fichier) {
            @unlink($this->dossierUpload.'/'.$fichier);
        }
        foreach ($this->temporaires as $fichier) {
            @unlink($fichier);
        }
        parent::tearDown();
    }

    /**
     * @return list<string>
     */
    private function listerUploads(): array
    {
        return is_dir($this->dossierUpload) ? array_values(array_diff(scandir($this->dossierUpload) ?: [], ['.', '..'])) : [];
    }

    private ?Category $sousCategorie = null;

    private function sousCategorie(): Category
    {
        return $this->sousCategorie ??= CategoryFactory::createOne(['name' => 'Rides', 'parent' => CategoryFactory::createOne(['name' => 'Cymbales'])]);
    }

    private function trouverProduit(string $nom): ?Product
    {
        $this->entityManager()->clear();

        return $this->entityManager()->getRepository(Product::class)->findOneBy(['name' => $nom]);
    }

    private function fichierTemporaire(string $extension): string
    {
        $chemin = sys_get_temp_dir().'/test-borne-'.bin2hex(random_bytes(4)).'.'.$extension;
        $this->temporaires[] = $chemin;

        return $chemin;
    }

    private function jpegDeLargeur(int $largeur, int $hauteur): string
    {
        $chemin = $this->fichierTemporaire('jpg');
        imagejpeg(imagecreatetruecolor($largeur, $hauteur), $chemin);

        return $chemin;
    }

    /**
     * PNG dont la fin est coupée : type MIME et dimensions lisibles, mais image illisible en entier.
     * (Un JPEG tronqué reste décodable par GD, d'où le PNG.).
     */
    private function pngCorrompu(): string
    {
        $image = imagecreatetruecolor(300, 300);
        for ($i = 0; $i < 3000; ++$i) {
            imagesetpixel($image, random_int(0, 299), random_int(0, 299), random_int(0, 0xFFFFFF));
        }
        $chemin = $this->fichierTemporaire('png');
        imagepng($image, $chemin);
        $contenu = (string) file_get_contents($chemin);
        file_put_contents($chemin, substr($contenu, 0, (int) (\strlen($contenu) * 0.6)));

        return $chemin;
    }

    private function creerProduitAvecImage(string $nom, string $fichier): Crawler
    {
        $categorie = $this->sousCategorie();
        $crawler = $this->client->request('GET', '/admin/produits/new');
        $form = $crawler->filter('form[name="Product"]')->form();
        $form->setValues([
            'Product[name]' => $nom,
            'Product[category]' => (string) $categorie->getId(),
            'Product[priceInCents]' => '25,00',
            'Product[stock]' => '2',
        ]);
        $champ = $form['Product[imageFile][file]'];
        \assert($champ instanceof FileFormField);
        $champ->upload($fichier);

        return $this->client->submit($form);
    }

    /**
     * @param array<string, string> $valeurs
     */
    private function soumettreProduit(array $valeurs): void
    {
        $categorie = $this->sousCategorie();
        $crawler = $this->client->request('GET', '/admin/produits/new');
        $form = $crawler->filter('form[name="Product"]')->form();
        $form->setValues($valeurs + [
            'Product[category]' => (string) $categorie->getId(),
            'Product[priceInCents]' => '10,00',
            'Product[stock]' => '1',
        ]);
        $this->client->submit($form);
    }

    public function testImageTropLargeRefusee(): void
    {
        $this->connecterAdmin();

        $this->creerProduitAvecImage('Image trop large', $this->jpegDeLargeur(4001, 10));

        self::assertResponseStatusCodeSame(422, 'Une image de 4001 px de large dépasse la limite de 4000 px.');
        self::assertNull($this->trouverProduit('Image trop large'), 'Aucun produit ne doit être créé.');
        self::assertSame($this->fichiersAvant, $this->listerUploads(), 'Aucun fichier ne doit être écrit.');
    }

    public function testImageAuxDimensionsLimitesAcceptee(): void
    {
        $this->connecterAdmin();

        $this->creerProduitAvecImage('Image à la limite', $this->jpegDeLargeur(4000, 10));

        self::assertResponseRedirects(null, null, 'Une image de 4000 px de large reste acceptée.');
        self::assertNotNull($this->trouverProduit('Image à la limite'));
    }

    public function testImageCorrompueRefusee(): void
    {
        $this->connecterAdmin();

        $this->creerProduitAvecImage('Image corrompue', $this->pngCorrompu());

        self::assertResponseStatusCodeSame(422, 'Un fichier PNG tronqué doit être refusé (detectCorrupted).');
        self::assertNull($this->trouverProduit('Image corrompue'));
        self::assertSame($this->fichiersAvant, $this->listerUploads(), 'Aucun fichier ne doit être écrit.');
    }

    public function testStockInitialAuPlafondAccepteEtAuDessusRefuse(): void
    {
        $this->connecterAdmin();

        $this->soumettreProduit(['Product[name]' => 'Stock plafond', 'Product[stock]' => '100000']);
        self::assertResponseRedirects(null, null, 'Un stock initial de 100 000 est accepté.');
        self::assertSame(100_000, $this->trouverProduit('Stock plafond')?->getStock());

        $this->soumettreProduit(['Product[name]' => 'Stock trop haut', 'Product[stock]' => '100001']);
        self::assertResponseStatusCodeSame(422, 'Un stock initial supérieur à 100 000 doit être refusé (pas de 500).');
        self::assertNull($this->trouverProduit('Stock trop haut'));
    }

    public function testPrixAuDessusDuPlafondRefuse(): void
    {
        $this->connecterAdmin();

        // 10 000,01 € = 1 000 001 centimes.
        $this->soumettreProduit(['Product[name]' => 'Prix 1000001', 'Product[priceInCents]' => '10000,01']);

        self::assertResponseStatusCodeSame(422, 'Un prix supérieur à 1 000 000 centimes doit être refusé.');
        self::assertNull($this->trouverProduit('Prix 1000001'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function positionsHorsBornes(): iterable
    {
        yield 'trop grande' => ['32768'];
        yield 'négative' => ['-1'];
    }

    #[DataProvider('positionsHorsBornes')]
    public function testPositionDeCategorieHorsBornesRefusee(string $position): void
    {
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', '/admin/categories/new');
        $form = $crawler->filter('form[name="Category"]')->form();
        $form->setValues(['Category[name]' => 'Hors bornes', 'Category[slug]' => 'hors-bornes', 'Category[position]' => $position]);
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422, \sprintf('La position « %s » doit être refusée sans erreur 500.', $position));
        $this->entityManager()->clear();
        self::assertNull($this->entityManager()->getRepository(Category::class)->findOneBy(['slug' => 'hors-bornes']));
    }

    public function testPositionDeCategorieAuxBornesAcceptee(): void
    {
        $this->connecterAdmin();

        foreach (['0', '32767'] as $position) {
            $crawler = $this->client->request('GET', '/admin/categories/new');
            $form = $crawler->filter('form[name="Category"]')->form();
            $form->setValues(['Category[name]' => 'Borne '.$position, 'Category[slug]' => 'borne-'.$position, 'Category[position]' => $position]);
            $this->client->submit($form);

            self::assertResponseRedirects(null, null, \sprintf('La position %s est dans les bornes.', $position));
        }
    }

    public function testFlashDAjustementDeStockEchappeLeNomDuProduit(): void
    {
        $this->connecterAdmin();
        $produit = ProductFactory::createOne(['name' => '<img src=x onerror=alert(1)>', 'stock' => 10]);

        $crawler = $this->client->request('GET', '/admin/produits/'.$produit->getId().'/stock');
        $form = $crawler->selectButton('Appliquer')->form(['stock_adjustment[delta]' => '5']);
        $this->client->submit($form, [], ['HTTP_ORIGIN' => 'http://localhost']);
        $crawler = $this->client->followRedirect();

        self::assertSelectorTextContains('body', 'nouveau stock : 15');
        self::assertCount(0, $crawler->filter('img[onerror]'), 'Aucune balise <img> issue du nom du produit ne doit être injectée.');
        self::assertCount(0, $crawler->filter('.flash img, [role="alert"] img, .alert img'), 'Le message Flash ne doit contenir aucune image.');
        $contenu = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<img src=x', $contenu, 'Le nom ne doit pas apparaître en HTML brut.');
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $contenu, 'Le nom doit apparaître échappé, une seule fois.');
        self::assertStringNotContainsString('&amp;lt;', $contenu, 'Le nom ne doit pas être échappé deux fois.');
    }

    public function testFlashDErreurDAjustementEchappeLeNomDuProduit(): void
    {
        $this->connecterAdmin();
        $produit = ProductFactory::createOne(['name' => '<img src=x onerror=alert(1)>', 'stock' => 3]);

        $crawler = $this->client->request('GET', '/admin/produits/'.$produit->getId().'/stock');
        $form = $crawler->selectButton('Appliquer')->form(['stock_adjustment[delta]' => '-4']);
        $crawler = $this->client->submit($form, [], ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertCount(0, $crawler->filter('img[onerror]'), 'Aucune balise <img> brute issue du nom du produit.');
        self::assertStringNotContainsString('<img src=x', (string) $this->client->getResponse()->getContent());
    }
}
