<?php

declare(strict_types=1);

namespace App\Tests\Functional\Durcissement;

use App\Entity\Order;
use App\Entity\User;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\CsrfAwareTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Passerelle factice désactivée (APP_FAKE_PAYMENT_ENABLED=0, ADR 0005) : commandes fermées, simulation en 404,
 * bandeau de démonstration absent. Le flag est forcé via l'environnement avant le démarrage du noyau
 * (.env.test reste à 1) et restauré après chaque test.
 */
final class PaiementIndisponibleTest extends WebTestCase
{
    use CsrfAwareTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private KernelBrowser $client;

    private string|false $ancienFlagEnv = false;

    private ?string $ancienFlagEnvTableau = null;

    protected function setUp(): void
    {
        $this->ancienFlagEnv = getenv('APP_FAKE_PAYMENT_ENABLED');
        $this->ancienFlagEnvTableau = $_ENV['APP_FAKE_PAYMENT_ENABLED'] ?? null;
    }

    protected function tearDown(): void
    {
        $this->definirFlag($this->ancienFlagEnvTableau ?? (false === $this->ancienFlagEnv ? null : $this->ancienFlagEnv));
        parent::tearDown();
    }

    /** Fixe (ou retire, avec null) le flag dans toutes les sources lues par Symfony. */
    private function definirFlag(?string $valeur): void
    {
        if (null === $valeur) {
            putenv('APP_FAKE_PAYMENT_ENABLED');
            unset($_ENV['APP_FAKE_PAYMENT_ENABLED'], $_SERVER['APP_FAKE_PAYMENT_ENABLED']);

            return;
        }
        putenv('APP_FAKE_PAYMENT_ENABLED='.$valeur);
        $_ENV['APP_FAKE_PAYMENT_ENABLED'] = $valeur;
        $_SERVER['APP_FAKE_PAYMENT_ENABLED'] = $valeur;
    }

    private function demarrer(string $flag): void
    {
        $this->definirFlag($flag);
        $this->client = static::createClient();
    }

    private function connecter(): User
    {
        $user = UserFactory::createOne(['firstName' => 'Claire', 'lastName' => 'Martin']);
        $this->client->loginUser($user);

        return $user;
    }

    private function nombreDeCommandes(): int
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Order::class)->count([]);
    }

    public function testCommandeFermeeQuandLePaiementEstIndisponible(): void
    {
        $this->demarrer('0');
        $this->connecter();
        $produit = ProductFactory::createOne(['priceInCents' => 1999, 'stock' => 20, 'isActive' => true]);
        $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client)->set('quantity', 1)->call('add');

        $this->client->request('GET', '/commande');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Commandes fermées');
        self::assertSelectorNotExists('form[name="checkout_address"]', 'Aucun formulaire de commande ne doit être proposé.');
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée.');
    }

    public function testPostSurCommandeNeCreeAucuneCommandeQuandLePaiementEstIndisponible(): void
    {
        $this->demarrer('0');
        $this->connecter();
        $produit = ProductFactory::createOne(['priceInCents' => 1999, 'stock' => 20, 'isActive' => true]);
        $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client)->set('quantity', 1)->call('add');

        $this->postWithCsrf($this->client, '/commande', [
            'checkout_address' => [
                'recipient' => 'Claire Martin',
                'line1' => '12 rue de la Paix',
                'postalCode' => '1000',
                'city' => 'Bruxelles',
                'country' => 'BE',
            ],
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Commandes fermées');
        self::assertSame(0, $this->nombreDeCommandes(), 'Un POST forgé ne doit pas créer de commande.');
    }

    public function testRoutesDeSimulationRepondent404QuandLePaiementEstIndisponible(): void
    {
        $this->demarrer('0');
        $user = $this->connecter();
        $commande = OrderFactory::createOne(['customer' => $user, 'lines' => [[ProductFactory::createOne(['priceInCents' => 2000, 'stock' => 10]), 1]]]);

        $this->client->request('GET', '/paiement/simulation/'.$commande->getId());
        self::assertResponseStatusCodeSame(404, 'La page de simulation ne doit pas exister.');

        foreach (['succes', 'echec', 'abandon'] as $issue) {
            $this->postWithCsrf($this->client, '/paiement/simulation/'.$commande->getId().'/'.$issue, ['_token' => 'csrf-token']);
            self::assertResponseStatusCodeSame(404, \sprintf('La simulation « %s » doit répondre 404.', $issue));
        }
    }

    public function testBandeauDeDemonstrationAbsentQuandLePaiementEstIndisponible(): void
    {
        $this->demarrer('0');

        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.demo-banner');
    }

    public function testBandeauDeDemonstrationPresentQuandLePaiementEstDisponible(): void
    {
        $this->demarrer('1');

        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.demo-banner');
        self::assertSelectorTextContains('.demo-banner', 'Site de démonstration');
    }

    public function testParcoursDeCommandeInchangeQuandLePaiementEstDisponible(): void
    {
        $this->demarrer('1');
        $this->connecter();
        $produit = ProductFactory::createOne(['priceInCents' => 1999, 'stock' => 20, 'isActive' => true]);
        $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client)->set('quantity', 2)->call('add');
        $page = $this->client->request('GET', '/commande');

        $formulaire = $page->selectButton('Valider la commande')->form([
            'checkout_address[recipient]' => 'Claire Martin',
            'checkout_address[line1]' => '12 rue de la Paix',
            'checkout_address[postalCode]' => '1000',
            'checkout_address[city]' => 'Bruxelles',
            'checkout_address[country]' => 'BE',
        ]);
        $this->client->submit($formulaire, [], ['HTTP_ORIGIN' => 'http://localhost']);

        $commande = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->findOneBy([]);
        self::assertNotNull($commande, 'La commande est créée.');
        self::assertResponseRedirects('/paiement/simulation/'.$commande->getId(), 303);
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(3, '.gateway__actions button[type="submit"]');
    }
}
