<?php

declare(strict_types=1);

namespace App\Tests\Functional\Durcissement;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\CsrfAwareTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Limiteurs « checkout », « payment » et « admin_write » (ADR 0005, décision 4 et 7) : réponse 429 au-delà du seuil.
 *
 * Les seuils de test (1000) sont larges : le test épuise le quota du client concerné d'un seul appel
 * (`consume(1000)`), sans boucle de requêtes. Chaque test utilise un utilisateur neuf donc une clé neuve.
 */
final class LimiteursTest extends WebTestCase
{
    use CsrfAwareTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function epuiser(string $limiteur, string $cle): void
    {
        /** @var RateLimiterFactoryInterface $usine */
        $usine = self::getContainer()->get('limiter.'.$limiteur);
        $usine->create($cle)->consume(1000);
    }

    private function nombreDeCommandes(): int
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Order::class)->count([]);
    }

    private function statutEnBase(Order $commande): OrderStatus
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Order::class, $commande->getId())->getStatus();
    }

    private function connecter(): User
    {
        $user = UserFactory::createOne(['firstName' => 'Claire', 'lastName' => 'Martin']);
        $this->client->loginUser($user);

        return $user;
    }

    public function testCheckoutRefuseAvec429EtNeCreeAucuneCommandeAuDelaDuSeuil(): void
    {
        $user = $this->connecter();
        $produit = ProductFactory::createOne(['priceInCents' => 1999, 'stock' => 20, 'isActive' => true]);
        $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client)->set('quantity', 1)->call('add');
        $page = $this->client->request('GET', '/commande');
        $formulaire = $page->selectButton('Valider la commande')->form([
            'checkout_address[recipient]' => 'Claire Martin',
            'checkout_address[line1]' => '12 rue de la Paix',
            'checkout_address[postalCode]' => '1000',
            'checkout_address[city]' => 'Bruxelles',
            'checkout_address[country]' => 'BE',
        ]);
        $this->epuiser('checkout', $user->getId()->toRfc4122());

        $this->client->submit($formulaire, [], ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('.flash--error', 'Trop de validations de commande');
        self::assertSame(0, $this->nombreDeCommandes(), 'La commande ne doit pas être créée quand le limiteur refuse.');
    }

    public function testSimulationDePaiementRefuseeAvec429EtCommandeInchangee(): void
    {
        $user = $this->connecter();
        $commande = OrderFactory::createOne(['customer' => $user, 'lines' => [[ProductFactory::createOne(['priceInCents' => 2000, 'stock' => 10]), 1]]]);
        $this->epuiser('payment', $user->getId()->toRfc4122());

        $this->postWithCsrf($this->client, '/paiement/simulation/'.$commande->getId().'/succes', ['_token' => 'csrf-token']);

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('.flash--error', 'Trop de simulations de paiement');
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande), 'L\'issue ne doit pas être traitée.');
    }

    public function testLimiteurDePaiementEstIndependantParClient(): void
    {
        $autre = UserFactory::createOne();
        $this->epuiser('payment', $autre->getId()->toRfc4122());
        $user = $this->connecter();
        $commande = OrderFactory::createOne(['customer' => $user, 'lines' => [[ProductFactory::createOne(['priceInCents' => 2000, 'stock' => 10]), 1]]]);

        $this->postWithCsrf($this->client, '/paiement/simulation/'.$commande->getId().'/echec', ['_token' => 'csrf-token']);

        self::assertResponseRedirects('/compte/commandes/'.$commande->getId(), 303);
    }

    public function testEcritureAdminRefuseeAvec429AuDelaDuSeuil(): void
    {
        $admin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        $this->client->loginUser($admin);
        $this->epuiser('admin_write', $admin->getUserIdentifier().'|127.0.0.1');

        $this->client->request('POST', '/admin/categories/new', [], [], ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseStatusCodeSame(429);
        self::assertStringContainsString('Trop de modifications', (string) $this->client->getResponse()->getContent());
        self::assertStringStartsWith('text/plain', (string) $this->client->getResponse()->headers->get('Content-Type'));
        self::assertTrue($this->client->getResponse()->headers->has('Retry-After'), 'L\'en-tête Retry-After est attendu.');
    }

    public function testLectureAdminNEstPasLimitee(): void
    {
        $admin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        $this->client->loginUser($admin);
        $this->epuiser('admin_write', $admin->getUserIdentifier().'|127.0.0.1');

        $this->client->request('GET', '/admin/categories');

        self::assertResponseIsSuccessful();
    }
}
