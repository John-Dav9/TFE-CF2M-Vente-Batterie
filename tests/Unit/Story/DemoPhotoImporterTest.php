<?php

declare(strict_types=1);

namespace App\Tests\Unit\Story;

use App\Story\DemoPhotoImporter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class DemoPhotoImporterTest extends TestCase
{
    private string $racine;
    private string $photos;
    private string $images;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir().'/demo-photos-'.bin2hex(random_bytes(4));
        $this->photos = $this->racine.'/photos';
        $this->images = $this->racine.'/images';
        mkdir($this->photos, 0775, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->racine);
    }

    public function testSansPhotoRenvoieNullEtNEcritRien(): void
    {
        $importer = new DemoPhotoImporter($this->photos, $this->images);

        self::assertNull($importer->find('crash'));
        self::assertNull($importer->import('crash', 'Crash Zildjian A Custom 17"'));
        self::assertDirectoryDoesNotExist($this->images);
    }

    public function testDossierDePhotosInexistantRenvoieNull(): void
    {
        $importer = new DemoPhotoImporter($this->racine.'/absent', $this->images);

        self::assertNull($importer->import('crash', 'Un produit'));
    }

    public function testLaPhotoEstReencodeeEtReduite(): void
    {
        $this->creerImage($this->photos.'/crash.png', 2400, 2400);
        $importer = new DemoPhotoImporter($this->photos, $this->images);

        $nom1 = $importer->import('crash', 'Crash Zildjian A Custom 17"');
        $nom2 = $importer->import('crash', 'Crash Sabian AAX 16"');

        $empreinte = substr(sha1_file($this->photos.'/crash.png') ?: '', 0, 8);
        self::assertSame('crash-zildjian-a-custom-17-'.$empreinte.'.jpg', $nom1);
        self::assertMatchesRegularExpression('/^[^\/]+\.(jpe?g|png|webp)$/', $nom1);
        self::assertLessThanOrEqual(255, \strlen($nom1));
        self::assertNotSame($nom1, $nom2, 'Chaque produit reçoit sa propre copie.');
        $taille = getimagesize($this->images.'/'.$nom1);
        self::assertIsArray($taille);
        self::assertSame(\IMAGETYPE_JPEG, $taille[2]);
        self::assertSame(DemoPhotoImporter::LARGEUR_MAX, $taille[0]);
        self::assertFileExists($this->images.'/'.$nom2);
        self::assertNotSame(sha1_file($this->photos.'/crash.png'), sha1_file($this->images.'/'.$nom1));
    }

    public function testLeNomChangeQuandLaPhotoChange(): void
    {
        $importer = new DemoPhotoImporter($this->photos, $this->images);
        $this->creerImage($this->photos.'/crash.png', 1200, 1200);
        $avant = $importer->import('crash', 'Crash test');
        self::assertSame($avant, $importer->import('crash', 'Crash test'), 'Nom déterministe.');

        $this->creerImage($this->photos.'/crash.png', 1300, 1300);
        self::assertNotSame($avant, $importer->import('crash', 'Crash test'));
    }

    public function testLaPhotoDuProduitPrimeSurCelleDeLaSousCategorie(): void
    {
        mkdir($this->photos.'/produits', 0775, true);
        $this->creerImage($this->photos.'/crash.png', 1200, 1200);
        $this->creerImage($this->photos.'/produits/crash-sabian-aax-16.webp', 1000, 1000, true);
        $importer = new DemoPhotoImporter($this->photos, $this->images);

        self::assertSame($this->photos.'/produits/crash-sabian-aax-16.webp', $importer->find('crash', 'crash-sabian-aax-16'));
        $avecPhotoProduit = $importer->import('crash', 'Crash Sabian AAX 16"');
        $sansPhotoProduit = $importer->import('crash', 'Crash Zildjian A Custom 17"');

        self::assertSame(1000, getimagesize($this->images.'/'.$avecPhotoProduit)[0] ?? null, 'Photo du produit utilisée.');
        self::assertSame(1200, getimagesize($this->images.'/'.$sansPhotoProduit)[0] ?? null, 'Repli sur la photo de la sous-catégorie.');
    }

    public function testPhotoDeProduitSeuleSansPhotoDeSousCategorie(): void
    {
        mkdir($this->photos.'/produits', 0775, true);
        $this->creerImage($this->photos.'/produits/ride-test.png', 1100, 1100);
        $importer = new DemoPhotoImporter($this->photos, $this->images);

        self::assertNotNull($importer->import('ride', 'Ride test'));
        self::assertNull($importer->import('ride', 'Autre ride'), 'Sans photo produit ni sous-catégorie : repli GD.');
    }

    public function testUneImageSouslaLargeurMaxNEstPasAgrandie(): void
    {
        $this->creerImage($this->photos.'/ride.jpeg', 1024, 1024, true);
        $nom = (new DemoPhotoImporter($this->photos, $this->images))->import('ride', 'Ride test');

        self::assertSame(1024, getimagesize($this->images.'/'.$nom)[0] ?? null);
    }

    public function testUnFichierQuiNEstPasUneImageEstRefuse(): void
    {
        file_put_contents($this->photos.'/crash.jpg', 'pas une image');

        $this->expectException(\RuntimeException::class);
        (new DemoPhotoImporter($this->photos, $this->images))->import('crash', 'Un produit');
    }

    public function testUneImageTropGrandeEstRefusee(): void
    {
        $this->creerImage($this->photos.'/crash.png', DemoPhotoImporter::DIMENSION_MAX_SOURCE + 1, 8);

        $this->expectException(\RuntimeException::class);
        (new DemoPhotoImporter($this->photos, $this->images))->import('crash', 'Un produit');
    }

    private function creerImage(string $chemin, int $largeur, int $hauteur, bool $jpeg = false): void
    {
        $image = imagecreatetruecolor($largeur, $hauteur);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 80, 40) ?: 0);
        $jpeg ? imagejpeg($image, $chemin) : imagepng($image, $chemin);
    }
}
