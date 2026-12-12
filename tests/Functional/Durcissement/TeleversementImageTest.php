<?php

declare(strict_types=1);

namespace App\Tests\Functional\Durcissement;

use App\Entity\Product;
use App\Factory\CategoryFactory;
use App\Tests\Functional\Admin\AdminWebTestCase;
use App\Tests\Unit\EventSubscriber\ProductImageSanitizerTest;
use Symfony\Component\DomCrawler\Field\FileFormField;

/**
 * Téléversement d'une image produit par le back-office (ADR 0005, décision 4) : réencodage GD au pre_upload
 * (plus d'EXIF) et nom aléatoire (le nom d'origine n'est jamais conservé).
 */
final class TeleversementImageTest extends AdminWebTestCase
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

    public function testImageAvecExifEstReencodeEtRenommee(): void
    {
        $this->connecterAdmin();
        $categorie = CategoryFactory::createOne(['name' => 'Rides', 'parent' => CategoryFactory::createOne(['name' => 'Cymbales'])]);
        $source = sys_get_temp_dir().'/maison-de-claire-secret.jpg';
        ProductImageSanitizerTest::jpegAvecExif($source);

        $crawler = $this->client->request('GET', '/admin/produits/new');
        $form = $crawler->filter('form[name="Product"]')->form();
        $form->setValues([
            'Product[name]' => 'Ride avec EXIF',
            'Product[category]' => (string) $categorie->getId(),
            'Product[priceInCents]' => '25,00',
            'Product[stock]' => '2',
        ]);
        $champ = $form['Product[imageFile][file]'];
        \assert($champ instanceof FileFormField);
        $champ->upload($source);
        $this->client->submit($form);
        @unlink($source);

        self::assertResponseRedirects(null, null, 'Un JPEG valide est accepté.');
        $this->entityManager()->clear();
        $produit = $this->entityManager()->getRepository(Product::class)->findOneBy(['name' => 'Ride avec EXIF']);
        $nom = $produit?->getImageFilename();
        self::assertNotNull($nom);
        self::assertStringNotContainsString('maison-de-claire', $nom, 'Le nom d\'origine ne doit pas survivre.');
        self::assertStringNotContainsString('secret', $nom);
        self::assertMatchesRegularExpression('/^[0-9a-f]{13,}\.jpg$/', $nom, 'Nom généré par UniqidNamer.');
        $stocke = (string) file_get_contents($this->dossierUpload.'/'.$nom);
        self::assertStringNotContainsString('Exif', $stocke, 'Le fichier conservé ne contient plus d\'EXIF.');
        self::assertStringNotContainsString('commentaire-secret', $stocke);
        self::assertNotFalse(getimagesizefromstring($stocke), 'Le fichier conservé reste une image valide.');
    }
}
