<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use SymfonyCasts\Bundle\VerifyEmail\Factory\UriSignerFactory;
use SymfonyCasts\Bundle\VerifyEmail\Generator\VerifyEmailTokenGenerator;
use SymfonyCasts\Bundle\VerifyEmail\Util\VerifyEmailQueryUtility;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelper;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Vérification de l'adresse email (ADR 0005, lot L3) : lien signé, blocage de la commande, renvoi.
 */
final class EmailVerificationTest extends WebTestCase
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

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function estVerifie(User $user): bool
    {
        $this->em()->clear();

        return $this->em()->find(User::class, $user->getId())->isVerified();
    }

    private function nonVerifieConnecte(): User
    {
        $user = UserFactory::new()->unverified()->create(['firstName' => 'Claire', 'lastName' => 'Martin']);
        $this->client->loginUser($user);

        return $user;
    }

    /** Génère un lien signé valable `$duree` secondes (négatif : déjà expiré) avec les mêmes secrets que l'application. */
    private function lienSigne(User $user, int $duree = 3600): string
    {
        $secret = (string) self::getContainer()->getParameter('kernel.secret');
        $helper = new VerifyEmailHelper(
            self::getContainer()->get('router'),
            (new UriSignerFactory($secret, 'signature'))->createUriSigner(),
            new VerifyEmailQueryUtility(),
            new VerifyEmailTokenGenerator($secret),
            $duree,
        );

        return $helper->generateSignature('app_verify_email', $user->getId()->toRfc4122(), $user->getEmail(), ['id' => $user->getId()->toRfc4122()])->getSignedUrl();
    }

    private function ajouterAuPanier(Product $produit): void
    {
        $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client)->set('quantity', 1)->call('add');
    }

    // ----- Lien de vérification -----

    public function testLienValideVerifieLeCompteEtAfficheUnFlash(): void
    {
        $user = UserFactory::new()->unverified()->create();

        $this->client->request('GET', $this->lienSigne($user));

        self::assertResponseRedirects('/connexion');
        self::assertTrue($this->estVerifie($user), 'Le lien valide doit vérifier le compte.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Votre adresse email est confirmée');
    }

    public function testLienValideOuvertConnecteRedirigeVersLeCompte(): void
    {
        $user = $this->nonVerifieConnecte();

        $this->client->request('GET', $this->lienSigne($user));

        self::assertResponseRedirects('/compte');
        self::assertTrue($this->estVerifie($user));
    }

    public function testLienRecuParEmailApresRenvoiVerifieLeCompte(): void
    {
        $user = UserFactory::new()->unverified()->create(['email' => 'lien@exemple.test']);
        $this->client->loginUser($user);
        $this->postWithCsrf($this->client, '/compte/verification/renvoyer', ['_token' => 'csrf-token']);
        $corps = (string) self::getMailerMessage()->getTextBody();
        self::assertSame(1, preg_match('#http://localhost/verification-email\?\S+#', $corps, $m), 'Le lien doit figurer dans l\'email.');

        $this->client->request('GET', $m[0]);

        self::assertTrue($this->estVerifie($user), 'Le lien reçu par email doit vérifier le compte.');
    }

    public function testLienAltereNeVerifiePas(): void
    {
        $user = UserFactory::new()->unverified()->create();
        $lien = $this->lienSigne($user);

        $this->client->request('GET', preg_replace('/signature=[^&]+/', 'signature=falsifiee', $lien));

        self::assertResponseRedirects('/connexion');
        self::assertFalse($this->estVerifie($user), 'Une signature falsifiée ne doit pas vérifier le compte.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'invalide ou a expiré');
    }

    public function testLienDontLEcheanceEstModifieeNeVerifiePas(): void
    {
        $user = UserFactory::new()->unverified()->create();
        $lien = $this->lienSigne($user, -60);
        $prolonge = preg_replace('/expires=\d+/', 'expires='.(time() + 86400), $lien);

        $this->client->request('GET', $prolonge);

        self::assertResponseRedirects('/connexion');
        self::assertFalse($this->estVerifie($user), 'Prolonger l\'échéance invalide la signature.');
    }

    public function testLienExpireNeVerifiePas(): void
    {
        $user = UserFactory::new()->unverified()->create();

        $this->client->request('GET', $this->lienSigne($user, -60));

        self::assertResponseRedirects('/connexion');
        self::assertFalse($this->estVerifie($user), 'Un lien expiré ne doit pas vérifier le compte.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'invalide ou a expiré');
    }

    public function testLienExpireOuvertConnecteRedirigeVersLaPageDeVerification(): void
    {
        $user = $this->nonVerifieConnecte();

        $this->client->request('GET', $this->lienSigne($user, -60));

        self::assertResponseRedirects('/compte/verification');
        self::assertFalse($this->estVerifie($user));
    }

    public function testLienPourUnAutreCompteNeVerifiePas(): void
    {
        $victime = UserFactory::new()->unverified()->create();
        $autre = UserFactory::new()->unverified()->create();
        // Lien valide pour « autre », mais l'identifiant visé est celui de la victime.
        $lien = str_replace($autre->getId()->toRfc4122(), $victime->getId()->toRfc4122(), $this->lienSigne($autre));

        $this->client->request('GET', $lien);

        self::assertFalse($this->estVerifie($victime), 'Un lien ne doit valoir que pour son propre compte.');
        self::assertFalse($this->estVerifie($autre));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function identifiantsInvalides(): iterable
    {
        yield 'absent' => [''];
        yield 'pas un uuid' => ['n-importe-quoi'];
        yield 'uuid inconnu' => ['0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('identifiantsInvalides')]
    public function testIdentifiantInvalideOuInconnuRepondComme(string $id): void
    {
        $this->client->request('GET', '/verification-email?id='.$id.'&expires='.(time() + 3600).'&signature=x&token=y');

        self::assertResponseRedirects('/connexion', null, 'Même réponse qu\'un lien altéré, sans erreur 500.');
    }

    // ----- Blocage de la commande -----

    public function testNonVerifieEstRedirigeDepuisLaCommande(): void
    {
        $this->nonVerifieConnecte();
        $this->ajouterAuPanier(ProductFactory::createOne(['stock' => 10, 'isActive' => true]));

        $this->client->request('GET', '/commande');

        self::assertResponseRedirects('/compte/verification', 303);
    }

    public function testNonVerifieNePeutPasSoumettreLaCommande(): void
    {
        $this->nonVerifieConnecte();
        $this->ajouterAuPanier(ProductFactory::createOne(['stock' => 10, 'isActive' => true]));

        $this->postWithCsrf($this->client, '/commande', []);

        self::assertResponseRedirects('/compte/verification', 303);
        self::assertSame(0, $this->em()->getRepository(Order::class)->count([]), 'Aucune commande pour un compte non vérifié.');
    }

    public function testNonVerifieEstRedirigeDepuisLePaiement(): void
    {
        $user = $this->nonVerifieConnecte();
        $produit = ProductFactory::createOne(['priceInCents' => 2000, 'stock' => 10]);
        $commande = OrderFactory::createOne(['customer' => $user, 'lines' => [[$produit, 1]]]);

        $this->client->request('GET', '/paiement/simulation/'.$commande->getId());
        self::assertResponseRedirects('/compte/verification', 303);

        $this->postWithCsrf($this->client, '/paiement/simulation/'.$commande->getId().'/succes', ['_token' => 'csrf-token']);
        self::assertResponseRedirects('/compte/verification', 303);
        $this->em()->clear();
        self::assertSame(OrderStatus::PendingPayment, $this->em()->find(Order::class, $commande->getId())->getStatus(), 'Le paiement ne doit pas être exécuté.');
    }

    public function testVerifieNEstPasBloque(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);
        $this->ajouterAuPanier(ProductFactory::createOne(['stock' => 10, 'isActive' => true]));

        $this->client->request('GET', '/commande');
        self::assertResponseIsSuccessful();

        $produit = ProductFactory::createOne(['priceInCents' => 2000, 'stock' => 10]);
        $commande = OrderFactory::createOne(['customer' => $user, 'lines' => [[$produit, 1]]]);
        $this->client->request('GET', '/paiement/simulation/'.$commande->getId());
        self::assertResponseIsSuccessful();
    }

    public function testVisiteurAnonymeRestePourLePareFeu(): void
    {
        $this->client->request('GET', '/commande');

        self::assertResponseRedirects('/connexion');
    }

    public function testApresVerificationLaCommandeDevientAccessible(): void
    {
        $user = $this->nonVerifieConnecte();
        $this->ajouterAuPanier(ProductFactory::createOne(['stock' => 10, 'isActive' => true]));
        $this->client->request('GET', '/commande');
        self::assertResponseRedirects('/compte/verification', 303);

        $this->client->request('GET', $this->lienSigne($user));
        $this->client->request('GET', '/commande');

        self::assertResponseIsSuccessful();
    }

    // ----- Page d'attente et renvoi -----

    public function testPageDAttenteAfficheLeBoutonDeRenvoi(): void
    {
        $this->nonVerifieConnecte();

        $this->client->request('GET', '/compte/verification');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[action="/compte/verification/renvoyer"] button[type="submit"]');
    }

    public function testPageDAttenteRedirigeUnCompteDejaVerifie(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/compte/verification');

        self::assertResponseRedirects('/compte');
    }

    public function testPageDAttenteExigeUneConnexion(): void
    {
        $this->client->request('GET', '/compte/verification');

        self::assertResponseRedirects('/connexion');
    }

    public function testRenvoiAvecJetonCsrfInvalideRepond403SansEmail(): void
    {
        $this->nonVerifieConnecte();

        $this->postFromForeignOrigin($this->client, '/compte/verification/renvoyer', ['_token' => 'csrf-token']);

        self::assertResponseStatusCodeSame(403);
        self::assertEmailCount(0);
    }

    public function testRenvoiSansJetonValideRepond403(): void
    {
        $this->nonVerifieConnecte();

        $this->postWithoutValidCsrf($this->client, '/compte/verification/renvoyer', ['_token' => 'jeton-falsifie']);

        self::assertResponseStatusCodeSame(403);
        self::assertEmailCount(0);
    }

    public function testRenvoiReussiEnvoieUnEmailEtAfficheUnFlash(): void
    {
        $user = $this->nonVerifieConnecte();

        $this->postWithCsrf($this->client, '/compte/verification/renvoyer', ['_token' => 'csrf-token']);

        self::assertResponseRedirects('/compte/verification', 303);
        self::assertEmailCount(1);
        self::assertEmailAddressContains(self::getMailerMessage(), 'To', $user->getEmail());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'nouvel email de confirmation');
    }

    public function testRenvoiPourUnCompteDejaVerifieNEnvoieRien(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->postWithCsrf($this->client, '/compte/verification/renvoyer', ['_token' => 'csrf-token']);

        self::assertResponseRedirects('/compte', 303);
        self::assertEmailCount(0);
    }

    public function testRenvoiAnonymeEstRefuse(): void
    {
        $this->postWithCsrf($this->client, '/compte/verification/renvoyer', ['_token' => 'csrf-token']);

        self::assertResponseRedirects('/connexion');
        self::assertEmailCount(0);
    }

    public function testLimiteurDeRenvoiRepond429SansEmail(): void
    {
        $user = $this->nonVerifieConnecte();
        $ip = '10.'.random_int(1, 254).'.'.random_int(1, 254).'.'.random_int(1, 254);
        $factory = new RateLimiterFactory(
            ['id' => 'verification_email', 'policy' => 'sliding_window', 'limit' => 1000, 'interval' => '1 hour'],
            new CacheStorage(self::getContainer()->get('cache.rate_limiter')),
        );
        $factory->create($user->getId()->toRfc4122().'|'.$ip)->consume(1000);

        $this->postWithCsrf($this->client, '/compte/verification/renvoyer', ['_token' => 'csrf-token'], ['REMOTE_ADDR' => $ip]);

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('[role="alert"]', 'Trop de demandes d\'envoi');
        self::assertEmailCount(0);
    }

    // ----- Interface : panier et compte -----

    public function testLePanierProposeCommanderAUnCompteVerifie(): void
    {
        $this->client->loginUser(UserFactory::createOne());
        $this->ajouterAuPanier(ProductFactory::createOne(['stock' => 10, 'isActive' => true]));

        $this->client->request('GET', '/panier');

        self::assertSelectorExists('.cart-actions-bar a[href="/commande"]');
        self::assertSelectorNotExists('.cart-actions-bar a[href="/compte/verification"]');
    }

    public function testLePanierProposeDeConfirmerLEmailAUnCompteNonVerifie(): void
    {
        $this->nonVerifieConnecte();
        $this->ajouterAuPanier(ProductFactory::createOne(['stock' => 10, 'isActive' => true]));

        $this->client->request('GET', '/panier');

        self::assertSelectorTextContains('.cart-actions-bar a[href="/compte/verification"]', 'Confirmer mon email pour commander');
        self::assertSelectorNotExists('.cart-actions-bar a[href="/commande"]');
    }

    public function testLePanierAnonymeProposeCommander(): void
    {
        $this->ajouterAuPanier(ProductFactory::createOne(['stock' => 10, 'isActive' => true]));

        $this->client->request('GET', '/panier');

        self::assertSelectorExists('.cart-actions-bar a[href="/commande"]');
    }

    public function testLeBandeauDuCompteNAppraitQuePourUnCompteNonVerifie(): void
    {
        $this->nonVerifieConnecte();
        $this->client->request('GET', '/compte');
        self::assertSelectorTextContains('.flash--error', 'pas encore confirmée');
        self::assertSelectorExists('.flash a[href="/compte/verification"]');

        $this->client->loginUser(UserFactory::createOne());
        $this->client->request('GET', '/compte');
        self::assertSelectorNotExists('.flash a[href="/compte/verification"]');
    }
}
