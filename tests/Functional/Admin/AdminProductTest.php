<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Category;
use App\Entity\Product;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\FileFormField;

final class AdminProductTest extends AdminWebTestCase
{
    private string $dossierUpload;

    /** @var list<string> */
    private array $fichiersAvant = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->dossierUpload = \dirname(__DIR__, 3).'/public/uploads/products';
        $this->fichiersAvant = $this->listerUploads();
    }

    protected function tearDown(): void
    {
        // Nettoie seulement les fichiers créés par le test.
        foreach (array_diff($this->listerUploads(), $this->fichiersAvant) as $fichier) {
            @unlink($this->dossierUpload.'/'.$fichier);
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

    private function sousCategorie(string $nom = 'Rides'): Category
    {
        return CategoryFactory::createOne(['name' => $nom, 'parent' => CategoryFactory::createOne(['name' => 'Racine '.$nom])]);
    }

    private function trouverParNom(string $nom): ?Product
    {
        $this->entityManager()->clear();

        return $this->entityManager()->getRepository(Product::class)->findOneBy(['name' => $nom]);
    }

    /**
     * @param array<string, mixed> $valeurs
     */
    private function creer(array $valeurs): Crawler
    {
        $crawler = $this->client->request('GET', '/admin/produits/new');
        $form = $crawler->filter('form[name="Product"]')->form();
        $form->setValues($valeurs);

        return $this->client->submit($form);
    }

    /**
     * Crée un fichier image temporaire (GD) du type demandé.
     */
    private function imageTemporaire(string $extension): string
    {
        $chemin = sys_get_temp_dir().'/test-produit-'.bin2hex(random_bytes(4)).'.'.$extension;
        $image = imagecreatetruecolor(20, 20);
        match ($extension) {
            'png' => imagepng($image, $chemin),
            'gif' => imagegif($image, $chemin),
            default => imagejpeg($image, $chemin),
        };

        return $chemin;
    }

    public function testCreationConvertitLePrixEnCentimesEntiers(): void
    {
        $this->connecterAdmin();
        $categorie = $this->sousCategorie();

        $this->creer([
            'Product[name]' => 'Caisse claire test',
            'Product[category]' => (string) $categorie->getId(),
            'Product[priceInCents]' => '19,99',
            'Product[stock]' => '7',
        ]);

        self::assertResponseRedirects(null, null, 'La création valide doit rediriger.');
        $produit = $this->trouverParNom('Caisse claire test');
        self::assertNotNull($produit);
        self::assertSame(1999, $produit->getPriceInCents(), '« 19,99 » doit devenir 1999 centimes (int).');
        self::assertSame(7, $produit->getStock(), 'Le stock initial saisi doit être appliqué.');
        self::assertSame($categorie->getId(), $produit->getCategory()->getId());
    }

    public function testPrixAuPlafondAccepteEtAuDessusRefuse(): void
    {
        $this->connecterAdmin();
        $categorie = $this->sousCategorie();

        $this->creer([
            'Product[name]' => 'Prix plafond',
            'Product[category]' => (string) $categorie->getId(),
            'Product[priceInCents]' => '10000,00',
            'Product[stock]' => '1',
        ]);
        self::assertResponseRedirects();
        self::assertSame(1_000_000, $this->trouverParNom('Prix plafond')?->getPriceInCents());

        $this->creer([
            'Product[name]' => 'Prix trop haut',
            'Product[category]' => (string) $categorie->getId(),
            'Product[priceInCents]' => '1000000',
            'Product[stock]' => '1',
        ]);
        self::assertResponseStatusCodeSame(422, 'Un prix au-dessus du plafond doit être refusé.');
        self::assertNull($this->trouverParNom('Prix trop haut'));
    }

    public function testPrixNulOuNegatifRefuse(): void
    {
        $this->connecterAdmin();
        $categorie = $this->sousCategorie();

        foreach (['0' => 'Prix nul', '-5' => 'Prix négatif'] as $prix => $nom) {
            $this->creer([
                'Product[name]' => $nom,
                'Product[category]' => (string) $categorie->getId(),
                'Product[priceInCents]' => (string) $prix,
                'Product[stock]' => '1',
            ]);

            self::assertResponseStatusCodeSame(422, \sprintf('Le prix « %s » doit être refusé.', $prix));
            self::assertNull($this->trouverParNom($nom), 'Aucun produit ne doit être créé.');
        }
    }

    public function testCategorieAbsenteRefuseeSansErreur500(): void
    {
        $this->connecterAdmin();
        $this->sousCategorie();

        $crawler = $this->client->request('GET', '/admin/produits/new');
        $form = $crawler->filter('form[name="Product"]')->form();
        $valeurs = $form->getPhpValues();
        $valeurs['Product']['name'] = 'Sans catégorie';
        $valeurs['Product']['category'] = '';
        $valeurs['Product']['priceInCents'] = '10,00';
        $valeurs['Product']['stock'] = '1';
        $this->client->request('POST', $form->getUri(), $valeurs);

        self::assertResponseStatusCodeSame(422, 'Une catégorie absente doit invalider le formulaire (pas de 500).');
        self::assertNull($this->trouverParNom('Sans catégorie'));
    }

    public function testCategorieRacineForgeeRefuseeSansErreur500(): void
    {
        $this->connecterAdmin();
        $racine = CategoryFactory::createOne(['name' => 'Racine seule']);
        $this->sousCategorie();

        $crawler = $this->client->request('GET', '/admin/produits/new');
        $form = $crawler->filter('form[name="Product"]')->form();
        $valeurs = $form->getPhpValues();
        $valeurs['Product']['name'] = 'Sur racine';
        $valeurs['Product']['category'] = (string) $racine->getId();
        $valeurs['Product']['priceInCents'] = '10,00';
        $valeurs['Product']['stock'] = '1';
        $this->client->request('POST', $form->getUri(), $valeurs);

        self::assertResponseStatusCodeSame(422, 'Une catégorie racine forgée doit être refusée (pas de 500).');
        self::assertNull($this->trouverParNom('Sur racine'));
    }

    public function testStockInitialNegatifRefuseSansErreur500(): void
    {
        $this->connecterAdmin();
        $categorie = $this->sousCategorie();

        $this->creer([
            'Product[name]' => 'Stock négatif',
            'Product[category]' => (string) $categorie->getId(),
            'Product[priceInCents]' => '10,00',
            'Product[stock]' => '-3',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->trouverParNom('Stock négatif'));
    }

    public function testTeleversementDUneImageValide(): void
    {
        $this->connecterAdmin();
        $categorie = $this->sousCategorie();
        $source = $this->imageTemporaire('png');

        $crawler = $this->client->request('GET', '/admin/produits/new');
        $form = $crawler->filter('form[name="Product"]')->form();
        $form->setValues([
            'Product[name]' => 'Avec image',
            'Product[category]' => (string) $categorie->getId(),
            'Product[priceInCents]' => '25,00',
            'Product[stock]' => '2',
        ]);
        $champ = $form['Product[imageFile][file]'];
        \assert($champ instanceof FileFormField);
        $champ->upload($source);
        $this->client->submit($form);
        @unlink($source);

        self::assertResponseRedirects(null, null, 'Une image PNG valide doit être acceptée.');
        $produit = $this->trouverParNom('Avec image');
        self::assertNotNull($produit?->getImageFilename(), 'Le nom du fichier doit être enregistré.');
        self::assertFileExists($this->dossierUpload.'/'.$produit->getImageFilename(), 'Le fichier doit exister dans le dossier d\'upload.');
    }

    public function testTeleversementDUnMauvaisTypeRefuse(): void
    {
        $this->connecterAdmin();
        $categorie = $this->sousCategorie();
        $source = $this->imageTemporaire('gif');

        $crawler = $this->client->request('GET', '/admin/produits/new');
        $form = $crawler->filter('form[name="Product"]')->form();
        $form->setValues([
            'Product[name]' => 'Image gif',
            'Product[category]' => (string) $categorie->getId(),
            'Product[priceInCents]' => '25,00',
            'Product[stock]' => '2',
        ]);
        $champ = $form['Product[imageFile][file]'];
        \assert($champ instanceof FileFormField);
        $champ->upload($source);
        $this->client->submit($form);
        @unlink($source);

        self::assertResponseStatusCodeSame(422, 'Un GIF n\'est pas un type autorisé.');
        self::assertNull($this->trouverParNom('Image gif'));
        self::assertSame($this->fichiersAvant, $this->listerUploads(), 'Aucun fichier ne doit être écrit.');
    }

    public function testEditionNeModifiePasLeStock(): void
    {
        $this->connecterAdmin();
        $produit = ProductFactory::createOne(['name' => 'Ancien nom', 'stock' => 9, 'priceInCents' => 1500]);

        $crawler = $this->client->request('GET', '/admin/produits/'.$produit->getId().'/edit');
        self::assertCount(0, $crawler->filter('[name="Product[stock]"]'), 'Le stock ne doit pas être un champ d\'édition.');
        $form = $crawler->filter('form[name="Product"]')->form();
        $form->setValues(['Product[name]' => 'Nouveau nom', 'Product[priceInCents]' => '17,50']);
        $this->client->submit($form);

        self::assertResponseRedirects();
        $relu = $this->relire(Product::class, $produit->getId());
        self::assertSame('Nouveau nom', $relu->getName());
        self::assertSame(1750, $relu->getPriceInCents());
        self::assertSame(9, $relu->getStock(), 'Le stock doit rester inchangé par l\'édition.');
    }

    public function testSuppressionInterditeEn403(): void
    {
        $this->connecterAdmin();
        $produit = ProductFactory::createOne();

        $this->client->request('POST', '/admin/produits/'.$produit->getId().'/delete', ['token' => 'x']);

        self::assertResponseStatusCodeSame(403, 'La suppression de produit est désactivée.');
        self::assertNotNull($this->relire(Product::class, $produit->getId()));
    }

    public function testAjustementDeStockParLeFormulaire(): void
    {
        $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 10]);

        $crawler = $this->client->request('GET', '/admin/produits/'.$produit->getId().'/stock');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', '10', 'Le stock actuel doit être affiché.');
        $form = $crawler->selectButton('Appliquer')->form(['stock_adjustment[delta]' => '5']);
        $this->client->submit($form, [], ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseRedirects(null, 303);
        self::assertSame(15, $this->relire(Product::class, $produit->getId())->getStock());
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'nouveau stock : 15', 'Le flash de succès doit être affiché.');
    }

    public function testAjustementNegatifSousZeroRefuseAvecFlash(): void
    {
        $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 3]);

        $crawler = $this->client->request('GET', '/admin/produits/'.$produit->getId().'/stock');
        $form = $crawler->selectButton('Appliquer')->form(['stock_adjustment[delta]' => '-4']);
        $this->client->submit($form, [], ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'rendrait le stock négatif', 'Un message d\'erreur doit être affiché.');
        self::assertSame(3, $this->relire(Product::class, $produit->getId())->getStock(), 'Le stock ne doit pas devenir négatif.');
    }

    public function testAjustementSansJetonCsrfRefuse(): void
    {
        $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 10]);

        $crawler = $this->client->request('GET', '/admin/produits/'.$produit->getId().'/stock');
        $form = $crawler->selectButton('Appliquer')->form(['stock_adjustment[delta]' => '5']);
        // Jeton falsifié et origine étrangère (BrowserKit ajouterait sinon un Referer same-origin).
        $valeurs = $form->getPhpValues();
        $valeurs['stock_adjustment']['_token'] = 'jeton-falsifie';
        $this->client->request('POST', $form->getUri(), $valeurs, [], ['HTTP_ORIGIN' => 'http://evil.example', 'HTTP_REFERER' => 'http://evil.example/']);

        self::assertSame(10, $this->relire(Product::class, $produit->getId())->getStock(), 'Sans jeton valide, le stock ne doit pas changer.');
    }

    public function testAjustementAvecSigneExplicitOuNulRefuse(): void
    {
        $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 10]);

        foreach (['0', '+5', 'abc', ''] as $saisie) {
            $crawler = $this->client->request('GET', '/admin/produits/'.$produit->getId().'/stock');
            $form = $crawler->selectButton('Appliquer')->form(['stock_adjustment[delta]' => $saisie]);
            $this->client->submit($form, [], ['HTTP_ORIGIN' => 'http://localhost']);

            self::assertResponseStatusCodeSame(422, \sprintf('La saisie « %s » doit être refusée.', $saisie));
        }
        self::assertSame(10, $this->relire(Product::class, $produit->getId())->getStock());
    }
}
