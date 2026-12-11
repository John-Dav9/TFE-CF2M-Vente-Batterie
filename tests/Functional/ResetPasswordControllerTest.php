<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\ResetPasswordRequest;
use App\Entity\User;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Mot de passe oublié (ADR 0005, lot L4) : réponse identique, lien à usage unique, comptes de démo exclus.
 */
final class ResetPasswordControllerTest extends WebTestCase
{
    use CsrfAwareTrait;
    use Factories;
    use ResetDatabase;

    private const ANCIEN = 'Ancien-Mot-De-Passe-42!';
    private const NOUVEAU = 'Nouveau-Mot-De-Passe-77!';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * Soumet le formulaire de demande.
     *
     * @param array<string, string> $server
     */
    private function demander(string $email, array $server = []): void
    {
        $page = $this->client->request('GET', '/mot-de-passe-oublie');
        $form = $page->selectButton('Envoyer le lien')->form(['reset_password_request_form[email]' => $email]);
        $this->client->submit($form, [], $server + ['HTTP_ORIGIN' => 'http://localhost']);
    }

    /** Lien de réinitialisation contenu dans le dernier email. */
    private function lienRecu(): string
    {
        $corps = (string) self::getMailerMessage()->getTextBody();
        self::assertSame(1, preg_match('#http://localhost/mot-de-passe-oublie/reinitialiser/\S+#', $corps, $m), 'Le lien doit figurer dans l\'email.');

        return $m[0];
    }

    private function relire(User $user): User
    {
        $this->em()->clear();

        return $this->em()->find(User::class, $user->getId());
    }

    private function motDePasseValide(User $user, string $motDePasse): bool
    {
        return self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($this->relire($user), $motDePasse);
    }

    /** Ouvre le lien (jeton rangé en session) et renvoie la page du formulaire. */
    private function ouvrirLeFormulaire(string $lien): \Symfony\Component\DomCrawler\Crawler
    {
        $this->client->request('GET', $lien);
        self::assertResponseRedirects('/mot-de-passe-oublie/reinitialiser');

        return $this->client->followRedirect();
    }

    private function soumettreLeFormulaire(\Symfony\Component\DomCrawler\Crawler $page, string $premier, ?string $second = null): void
    {
        $form = $page->selectButton('Enregistrer')->form([
            'reset_password_form[plainPassword][first]' => $premier,
            'reset_password_form[plainPassword][second]' => $second ?? $premier,
        ]);
        $this->client->submit($form, [], ['HTTP_ORIGIN' => 'http://localhost']);
    }

    // ----- Demande -----

    public function testLaPageDeDemandeEstAccessibleEtLieeDepuisLaConnexion(): void
    {
        $this->client->request('GET', '/connexion');
        self::assertSelectorExists('a[href="/mot-de-passe-oublie"]');

        $this->client->request('GET', '/mot-de-passe-oublie');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="reset_password_request_form[email]"]');
    }

    public function testReponseIdentiqueQueLeCompteExisteOuNon(): void
    {
        UserFactory::createOne(['email' => 'reel@exemple.test', 'password' => self::ANCIEN]);
        UserFactory::createOne(['email' => 'demo@demo.test', 'roles' => ['ROLE_DEMO']]);

        $reponses = [];
        foreach (['reel@exemple.test', 'inconnu@exemple.test', 'demo@demo.test'] as $email) {
            $this->demander($email);
            $reponses[$email] = [
                $this->client->getResponse()->getStatusCode(),
                $this->client->getResponse()->headers->get('Location'),
            ];
        }

        self::assertSame([303, '/mot-de-passe-oublie/email-envoye'], $reponses['reel@exemple.test']);
        self::assertSame($reponses['reel@exemple.test'], $reponses['inconnu@exemple.test'], 'Un compte inconnu ne doit pas se distinguer d\'un compte réel.');
        self::assertSame($reponses['reel@exemple.test'], $reponses['demo@demo.test'], 'Un compte de démo ne doit pas se distinguer d\'un compte réel.');
    }

    public function testLaPageDeConfirmationEstNeutre(): void
    {
        $this->client->request('GET', '/mot-de-passe-oublie/email-envoye');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Si un compte correspond');
    }

    public function testEmailEnvoyeSeulementPourLeCompteReel(): void
    {
        UserFactory::createOne(['email' => 'reel@exemple.test']);

        $this->demander('inconnu@exemple.test');
        self::assertEmailCount(0);

        $this->demander('reel@exemple.test');
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'To', 'reel@exemple.test');
        self::assertEmailSubjectContains($email, 'Réinitialisation de votre mot de passe');
    }

    public function testAucunEmailPourUnCompteDeDemo(): void
    {
        UserFactory::createOne(['email' => 'claire@demo.test', 'roles' => ['ROLE_DEMO']]);

        $this->demander('claire@demo.test');

        self::assertResponseRedirects('/mot-de-passe-oublie/email-envoye', 303);
        self::assertEmailCount(0);
        self::assertSame(0, $this->em()->getRepository(ResetPasswordRequest::class)->count([]), 'Aucune demande ne doit être enregistrée pour un compte de démo.');
    }

    public function testAdminDeDemoNEstPasReinitialisable(): void
    {
        UserFactory::createOne(['email' => 'admin@demo.test', 'roles' => ['ROLE_ADMIN', 'ROLE_DEMO']]);

        $this->demander('admin@demo.test');

        self::assertEmailCount(0);
    }

    public function testLEmailEstTrouveSansTenirCompteDeLaCasseNiDesEspaces(): void
    {
        UserFactory::createOne(['email' => 'reel@exemple.test']);

        $this->demander('  REEL@Exemple.TEST ');

        self::assertEmailCount(1);
    }

    public function testDeuxiemeDemandeDansLHeureReponseIdentiqueSansNouvelEmail(): void
    {
        UserFactory::createOne(['email' => 'reel@exemple.test']);

        $this->demander('reel@exemple.test');
        $premiere = $this->client->getResponse()->headers->get('Location');
        $this->demander('reel@exemple.test');

        self::assertSame($premiere, $this->client->getResponse()->headers->get('Location'));
        self::assertEmailCount(0, message: 'La seconde demande ne doit pas renvoyer d\'email.');
    }

    public function testEmailInvalideRepond422(): void
    {
        $this->demander('pas-un-email');

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
    }

    public function testDemandeSansJetonCsrfValideEstRefusee(): void
    {
        UserFactory::createOne(['email' => 'reel@exemple.test']);

        $this->client->request('POST', '/mot-de-passe-oublie', ['reset_password_request_form' => ['email' => 'reel@exemple.test', '_token' => 'jeton-falsifie']]);

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
    }

    public function testLimiteurDeDemandeRepond429SansTraiter(): void
    {
        UserFactory::createOne(['email' => 'reel@exemple.test']);
        $ip = '10.'.random_int(1, 254).'.'.random_int(1, 254).'.'.random_int(1, 254);
        $factory = new RateLimiterFactory(
            ['id' => 'password_reset', 'policy' => 'sliding_window', 'limit' => 1000, 'interval' => '1 hour'],
            new CacheStorage(self::getContainer()->get('cache.rate_limiter')),
        );
        $factory->create($ip)->consume(1000);

        $this->demander('reel@exemple.test', ['REMOTE_ADDR' => $ip]);

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('[role="alert"]', 'Trop de demandes');
        self::assertEmailCount(0);
    }

    // ----- Réinitialisation -----

    public function testReinitialisationCompleteChangeLeMotDePasseEtVerifieLEmail(): void
    {
        $user = UserFactory::new()->unverified()->create(['email' => 'reel@exemple.test', 'password' => self::ANCIEN]);
        $this->demander('reel@exemple.test');
        $page = $this->ouvrirLeFormulaire($this->lienRecu());
        self::assertResponseIsSuccessful();

        $this->soumettreLeFormulaire($page, self::NOUVEAU);

        self::assertResponseRedirects('/connexion', 303);
        self::assertTrue($this->motDePasseValide($user, self::NOUVEAU), 'Le nouveau mot de passe doit être utilisable.');
        self::assertFalse($this->motDePasseValide($user, self::ANCIEN), 'L\'ancien mot de passe doit être refusé.');
        self::assertTrue($this->relire($user)->isVerified(), 'Recevoir le lien prouve la possession de la boîte : email vérifié.');
        self::assertSame(0, $this->em()->getRepository(ResetPasswordRequest::class)->count([]), 'La demande doit être consommée.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Votre mot de passe a été modifié');
    }

    public function testLeNouveauMotDePasseOuvreUneSession(): void
    {
        UserFactory::createOne(['email' => 'reel@exemple.test', 'password' => self::ANCIEN]);
        $this->demander('reel@exemple.test');
        $this->soumettreLeFormulaire($this->ouvrirLeFormulaire($this->lienRecu()), self::NOUVEAU);

        $page = $this->client->request('GET', '/connexion');
        $this->client->submit($page->selectButton('Se connecter')->form(['_username' => 'reel@exemple.test', '_password' => self::NOUVEAU]), [], ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseRedirects();
        $this->client->request('GET', '/compte');
        self::assertResponseIsSuccessful('Connexion avec le nouveau mot de passe.');
    }

    public function testLeLienEstAUsageUnique(): void
    {
        UserFactory::createOne(['email' => 'reel@exemple.test', 'password' => self::ANCIEN]);
        $this->demander('reel@exemple.test');
        $lien = $this->lienRecu();
        $this->soumettreLeFormulaire($this->ouvrirLeFormulaire($lien), self::NOUVEAU);

        $this->client->request('GET', $lien);
        $this->client->followRedirect();

        self::assertResponseRedirects('/mot-de-passe-oublie');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'invalide ou a expiré');
    }

    public function testJetonInvalideRedirigeAvecUnFlash(): void
    {
        $this->client->request('GET', '/mot-de-passe-oublie/reinitialiser/'.str_repeat('a', 40));
        $this->client->followRedirect();

        self::assertResponseRedirects('/mot-de-passe-oublie');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'Ce lien de réinitialisation est invalide ou a expiré');
    }

    public function testJetonExpireRedirigeAvecUnFlashEtNeChangeRien(): void
    {
        $user = UserFactory::createOne(['email' => 'reel@exemple.test', 'password' => self::ANCIEN]);
        $this->demander('reel@exemple.test');
        $lien = $this->lienRecu();

        Clock::set(new MockClock('+2 hours'));
        $this->client->request('GET', $lien);
        $this->client->followRedirect();

        self::assertResponseRedirects('/mot-de-passe-oublie');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'invalide ou a expiré');
        self::assertTrue($this->motDePasseValide($user, self::ANCIEN), 'Le mot de passe ne doit pas changer.');
    }

    public function testSansJetonEnSessionLaPageRepond404(): void
    {
        $this->client->request('GET', '/mot-de-passe-oublie/reinitialiser');

        self::assertResponseStatusCodeSame(404);
    }

    public function testLeJetonQuitteLURLEtLaSessionEstNettoyee(): void
    {
        UserFactory::createOne(['email' => 'reel@exemple.test', 'password' => self::ANCIEN]);
        $this->demander('reel@exemple.test');
        $lien = $this->lienRecu();
        $this->client->request('GET', $lien);
        self::assertResponseRedirects('/mot-de-passe-oublie/reinitialiser');
        self::assertStringNotContainsString('reinitialiser/', (string) $this->client->getResponse()->headers->get('Location'), 'Le jeton ne doit plus figurer dans l\'URL.');
        $page = $this->client->followRedirect();
        $this->soumettreLeFormulaire($page, self::NOUVEAU);

        $this->client->request('GET', '/mot-de-passe-oublie/reinitialiser');

        self::assertResponseStatusCodeSame(404, 'Le jeton ne doit plus être en session après la réinitialisation.');
    }

    /**
     * @return iterable<string, array{string, ?string, string}>
     */
    public static function motsDePasseRefuses(): iterable
    {
        yield 'trop court' => ['Court-1!', null, 'au moins 12 caractères'];
        yield 'trop faible' => ['aaaaaaaaaaaaaaaa', null, 'trop faible'];
        yield 'différents' => ['Nouveau-Mot-De-Passe-77!', 'Autre-Mot-De-Passe-99!', 'identiques'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('motsDePasseRefuses')]
    public function testMotDePasseNonConformeEstRefuse(string $premier, ?string $second, string $message): void
    {
        $user = UserFactory::createOne(['email' => 'reel@exemple.test', 'password' => self::ANCIEN]);
        $this->demander('reel@exemple.test');
        $page = $this->ouvrirLeFormulaire($this->lienRecu());

        $this->soumettreLeFormulaire($page, $premier, $second);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', $message);
        self::assertTrue($this->motDePasseValide($user, self::ANCIEN), 'Le mot de passe ne doit pas changer.');
    }

    public function testUnCompteDeDemoNEstJamaisReinitialisable(): void
    {
        $demo = UserFactory::createOne(['email' => 'claire@demo.test', 'roles' => ['ROLE_DEMO'], 'password' => self::ANCIEN]);
        // Jeton valide forgé directement auprès de la bibliothèque (le service refuse de le créer par la demande).
        $jeton = self::getContainer()->get(\SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface::class)->generateResetToken($this->relire($demo));

        $this->client->request('GET', '/mot-de-passe-oublie/reinitialiser/'.$jeton->getToken());
        $this->client->followRedirect();

        self::assertResponseRedirects('/mot-de-passe-oublie');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'invalide ou a expiré');
        self::assertTrue($this->motDePasseValide($demo, self::ANCIEN), 'Le mot de passe d\'un compte de démo ne change jamais.');
    }

    public function testLEmailNeReprendPasDeDonneesSaisiesParUnTiers(): void
    {
        UserFactory::createOne(['email' => 'reel@exemple.test', 'firstName' => 'Zoé', 'lastName' => 'Verdier']);

        $this->demander('reel@exemple.test');

        $email = self::getMailerMessage();
        self::assertStringNotContainsString('Zoé', (string) $email->getTextBody());
        self::assertStringNotContainsString('Verdier', (string) $email->getHtmlBody());
    }
}
