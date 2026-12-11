<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AuthenticationTest extends WebTestCase
{
    use CsrfAwareTrait;
    use Factories;
    use ResetDatabase;

    private const MOT_DE_PASSE = 'Mot-De-Passe-Connu-2026!';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /**
     * @param list<string> $roles
     */
    private function creerClient(string $email = 'claire@test.local', array $roles = []): User
    {
        return UserFactory::createOne(['email' => $email, 'firstName' => 'Claire', 'lastName' => 'Martin', 'password' => self::MOT_DE_PASSE, 'roles' => $roles]);
    }

    /** Adresse IP unique par test : isole le limiteur de tentatives entre tests (cache filesystem persistant). */
    private function ipUnique(): string
    {
        return '10.'.random_int(1, 254).'.'.random_int(1, 254).'.'.random_int(1, 254);
    }

    public function testPageDeConnexion(): void
    {
        $this->client->request('GET', '/connexion');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form input[name="_username"]');
        self::assertSelectorExists('form input[name="_password"]');
        self::assertSelectorExists('form input[name="_csrf_token"]');
    }

    public function testConnexionReussieRedirigeVersAccueil(): void
    {
        $this->creerClient();

        $this->postWithCsrf($this->client, '/connexion', ['_username' => 'claire@test.local', '_password' => self::MOT_DE_PASSE], ['REMOTE_ADDR' => $this->ipUnique()]);

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.account-nav__user', 'Bonjour Claire');
    }

    public function testMauvaisMotDePasse(): void
    {
        $this->creerClient();

        $this->postWithCsrf($this->client, '/connexion', ['_username' => 'claire@test.local', '_password' => 'mauvais'], ['REMOTE_ADDR' => $this->ipUnique()]);
        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'Identifiants invalides.');
    }

    public function testLimitationApresCinqEchecs(): void
    {
        $this->creerClient();
        $ip = $this->ipUnique();

        for ($i = 0; $i < 5; ++$i) {
            $this->postWithCsrf($this->client, '/connexion', ['_username' => 'claire@test.local', '_password' => 'mauvais'], ['REMOTE_ADDR' => $ip]);
        }
        // 6e tentative avec le BON mot de passe : refusée par le limiteur.
        $this->postWithCsrf($this->client, '/connexion', ['_username' => 'claire@test.local', '_password' => self::MOT_DE_PASSE], ['REMOTE_ADDR' => $ip]);
        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'Trop de tentatives de connexion');
        self::assertSelectorExists('.account-nav a[href="/inscription"]', 'L\'utilisateur ne doit pas être connecté.');
    }

    public function testConnexionSansJetonValideEstRejetee(): void
    {
        $this->creerClient();

        $this->postWithoutValidCsrf($this->client, '/connexion', ['_username' => 'claire@test.local', '_password' => self::MOT_DE_PASSE], ['REMOTE_ADDR' => $this->ipUnique()]);
        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'Jeton CSRF invalide');
        self::assertSelectorNotExists('.account-nav__user', 'Aucune connexion sans jeton valide.');
    }

    public function testConnexionDepuisOrigineEtrangereEstRejetee(): void
    {
        $this->creerClient();

        $this->postFromForeignOrigin($this->client, '/connexion', ['_username' => 'claire@test.local', '_password' => self::MOT_DE_PASSE], ['REMOTE_ADDR' => $this->ipUnique()]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'Jeton CSRF invalide');
    }

    public function testDeconnexionPostAvecJeton(): void
    {
        $user = $this->creerClient();
        $this->client->loginUser($user);

        $this->postWithCsrf($this->client, '/deconnexion');
        self::assertResponseRedirects('/');
        $this->client->followRedirect();

        self::assertSelectorExists('.account-nav a[href="/connexion"]', 'Après déconnexion, le lien Connexion réapparaît.');
        $this->client->request('GET', '/compte');
        self::assertResponseRedirects('/connexion');
    }

    public function testDeconnexionSansJetonValideEstRejetee(): void
    {
        $user = $this->creerClient();
        $this->client->loginUser($user);

        $this->postWithoutValidCsrf($this->client, '/deconnexion');

        self::assertResponseStatusCodeSame(403, 'Un jeton CSRF invalide à la déconnexion est refusé (accès interdit).');
        $this->client->request('GET', '/compte');
        self::assertResponseIsSuccessful('L\'utilisateur doit rester connecté.');
    }

    public function testDeconnexionEnGetRefusee(): void
    {
        $this->client->loginUser($this->creerClient());

        $this->client->request('GET', '/deconnexion');

        self::assertResponseStatusCodeSame(405);
    }

    public function testCompteAnonymeRedirigeVersConnexion(): void
    {
        $this->client->request('GET', '/compte');

        self::assertResponseRedirects('/connexion');
    }

    public function testCompteConnecteAfficheNomEtEmail(): void
    {
        $this->client->loginUser($this->creerClient());

        $this->client->request('GET', '/compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.account', 'Claire Martin');
        self::assertSelectorTextContains('.account', 'claire@test.local');
    }

    /**
     * Aucune route /admin n'existe avant l'étape 11 : le routeur (priorité 32) répond 404 avant le pare-feu
     * (priorité 8), quel que soit l'utilisateur. access_control est donc vérifié via la table d'accès,
     * en attendant le back-office.
     */
    public function testAdminInexistantRepond404MemePourAnonyme(): void
    {
        $this->client->request('GET', '/admin/quelconque');

        self::assertResponseStatusCodeSame(404);
    }

    public function testAccessControlExigeRoleAdminSousAdmin(): void
    {
        $accessMap = static::getContainer()->get('security.access_map');

        [$attributs] = $accessMap->getPatterns(Request::create('/admin/quelconque'));
        self::assertSame(['ROLE_ADMIN'], $attributs);
        [$attributs] = $accessMap->getPatterns(Request::create('/compte'));
        self::assertSame(['ROLE_USER'], $attributs);
        [$attributs] = $accessMap->getPatterns(Request::create('/catalogue'));
        self::assertSame([], $attributs ?? [], 'Le catalogue reste public.');
    }

    public function testHierarchieRoleAdminInclutRoleUser(): void
    {
        $admin = $this->creerClient('admin@test.local', ['ROLE_ADMIN']);
        $this->client->loginUser($admin);
        $this->client->request('GET', '/');

        $hierarchie = static::getContainer()->get('security.role_hierarchy');
        self::assertContains('ROLE_USER', $hierarchie->getReachableRoleNames(['ROLE_ADMIN']));
        self::assertNotContains('ROLE_ADMIN', $hierarchie->getReachableRoleNames(['ROLE_USER']));
    }

    public function testAdminHeriteDeRoleUser(): void
    {
        $this->client->loginUser($this->creerClient('admin@test.local', ['ROLE_ADMIN']));

        $this->client->request('GET', '/compte');

        self::assertResponseIsSuccessful('ROLE_ADMIN doit hériter de ROLE_USER.');
    }

    public function testConnexionEtInscriptionRedirigentUnUtilisateurConnecte(): void
    {
        $this->client->loginUser($this->creerClient());

        $this->client->request('GET', '/connexion');
        self::assertResponseRedirects('/compte');

        $this->client->request('GET', '/inscription');
        self::assertResponseRedirects('/compte');
    }

    public function testEnTeteAnonyme(): void
    {
        $this->client->request('GET', '/');

        self::assertSelectorExists('.account-nav a[href="/connexion"]');
        self::assertSelectorExists('.account-nav a[href="/inscription"]');
        self::assertSelectorNotExists('.account-nav__user');
        self::assertSelectorNotExists('.account-nav form[action="/deconnexion"]');
    }

    public function testEnTeteConnecte(): void
    {
        $this->client->loginUser($this->creerClient());

        $this->client->request('GET', '/');

        self::assertSelectorTextContains('.account-nav__user', 'Bonjour Claire');
        self::assertSelectorExists('.account-nav a[href="/compte"]');
        self::assertSelectorExists('.account-nav form[action="/deconnexion"] button');
        self::assertSelectorNotExists('.account-nav a[href="/connexion"]');
        self::assertSelectorNotExists('.account-nav a[href="/inscription"]');
    }

    public function testAccountControllerPorteIsGrantedRoleUser(): void
    {
        // Défense en profondeur : même si access_control était modifié, le contrôleur reste protégé.
        $attributs = (new \ReflectionClass(\App\Controller\AccountController::class))->getAttributes(\Symfony\Component\Security\Http\Attribute\IsGranted::class);

        self::assertCount(1, $attributs);
        self::assertSame('ROLE_USER', $attributs[0]->newInstance()->attribute);
    }
}
