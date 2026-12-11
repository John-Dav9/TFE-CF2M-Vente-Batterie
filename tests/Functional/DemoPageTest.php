<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Page /demo (ADR 0005, lot L6) : 404 hors mode démo, présentation des comptes sinon.
 *
 * `APP_DEMO_MODE` est lu à l'instanciation du contrôleur : on le force dans l'environnement avant
 * de démarrer un noyau neuf, puis on le restaure (aucune fuite vers les autres tests).
 */
final class DemoPageTest extends WebTestCase
{
    private ?string $ancienneValeur = null;

    protected function setUp(): void
    {
        $this->ancienneValeur = $_SERVER['APP_DEMO_MODE'] ?? null;
    }

    protected function tearDown(): void
    {
        $this->forcerModeDemo($this->ancienneValeur);
        parent::tearDown();
    }

    private function forcerModeDemo(?string $valeur): void
    {
        if (null === $valeur) {
            unset($_SERVER['APP_DEMO_MODE'], $_ENV['APP_DEMO_MODE']);
            putenv('APP_DEMO_MODE');

            return;
        }
        $_SERVER['APP_DEMO_MODE'] = $_ENV['APP_DEMO_MODE'] = $valeur;
        putenv('APP_DEMO_MODE='.$valeur);
    }

    public function testLaPageRepond404QuandLeModeDemoEstDesactive(): void
    {
        $this->forcerModeDemo('0');
        $client = static::createClient();

        $client->request('GET', '/demo');

        self::assertResponseStatusCodeSame(404);
    }

    public function testLaPageRepond404ParDefautEnTest(): void
    {
        $client = static::createClient();

        $client->request('GET', '/demo');

        self::assertResponseStatusCodeSame(404, 'APP_DEMO_MODE vaut 0 dans l\'environnement de test.');
    }

    public function testLaPageRepond200QuandLeModeDemoEstActive(): void
    {
        $this->forcerModeDemo('1');
        $client = static::createClient();

        $client->request('GET', '/demo');

        self::assertResponseIsSuccessful();
        foreach (['admin@demo.test', 'claire@demo.test', 'thomas@demo.test', 'amina@demo.test', 'demo1234'] as $attendu) {
            self::assertSelectorTextContains('body', $attendu);
        }
    }

    public function testLaPageEstPubliqueQuandLeModeDemoEstActive(): void
    {
        $this->forcerModeDemo('1');
        $client = static::createClient();

        $client->request('GET', '/demo');

        self::assertResponseStatusCodeSame(200, 'Aucune connexion ne doit être exigée.');
    }
}
