<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Non-régression : LiipImagine ne lit que dans public/uploads/products (data_root),
 * donc pas de miniature de miniature ni de chemin « uploads/products/... » imbriqué.
 */
final class MiniatureControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    private string $dossierUpload;

    private string $dossierCache;

    private string $nomFichier;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $racine = \dirname(__DIR__, 2);
        $this->dossierUpload = $racine.'/public/uploads/products';
        $this->dossierCache = $racine.'/public/media/cache';
        $this->nomFichier = 'test-miniature-'.bin2hex(random_bytes(4)).'.jpg';

        if (!is_dir($this->dossierUpload)) {
            mkdir($this->dossierUpload, 0o775, true);
        }
        $image = imagecreatetruecolor(400, 400);
        imagejpeg($image, $this->dossierUpload.'/'.$this->nomFichier);
    }

    protected function tearDown(): void
    {
        @unlink($this->dossierUpload.'/'.$this->nomFichier);
        foreach (['product_thumb', 'product_detail'] as $filtre) {
            foreach (glob($this->dossierCache.'/'.$filtre.'/'.$this->nomFichier.'*') ?: [] as $fichier) {
                @unlink($fichier);
            }
        }
        parent::tearDown();
    }

    public function testMiniatureNormaleParNomDeFichierRedirige(): void
    {
        $this->client->request('GET', '/media/cache/resolve/product_thumb/'.$this->nomFichier);

        self::assertResponseStatusCodeSame(302, 'Une miniature demandée par nom de fichier seul doit rediriger vers le cache.');
        self::assertStringContainsString('/media/cache/product_thumb/'.$this->nomFichier, (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testMiniatureDeMiniatureImbriqueeEstIntrouvable(): void
    {
        $this->client->request('GET', '/media/cache/resolve/product_thumb/media/cache/product_detail/'.$this->nomFichier);

        self::assertResponseStatusCodeSame(404, 'Une miniature de miniature ne doit rien générer.');
    }

    public function testCheminAvecDossierDeTeleversementEstIntrouvable(): void
    {
        $this->client->request('GET', '/media/cache/resolve/product_thumb/uploads/products/'.$this->nomFichier);

        self::assertResponseStatusCodeSame(404, 'Le chemin doit être le nom de fichier seul : uploads/products/... n\'existe pas sous data_root.');
        self::assertFileDoesNotExist($this->dossierCache.'/product_thumb/uploads/products/'.$this->nomFichier, 'Aucune miniature ne doit être écrite.');
    }

    public function testRemonteeDeDossierEstRefusee(): void
    {
        $this->client->request('GET', '/media/cache/resolve/product_thumb/../../../composer.json');

        self::assertContains($this->client->getResponse()->getStatusCode(), [400, 404], 'Aucune lecture hors de data_root.');
    }
}
