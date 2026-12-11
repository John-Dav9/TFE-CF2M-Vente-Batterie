<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class RegistrationControllerTest extends WebTestCase
{
    use CsrfAwareTrait;
    use Factories;
    use ResetDatabase;

    private const MOT_DE_PASSE = 'Un-Mot-De-Passe-Solide-42!';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /**
     * @param array<string, mixed> $surcharge
     * @param array<string, mixed> $server
     */
    private function soumettre(array $surcharge = [], array $server = []): void
    {
        $champs = array_replace([
            'email' => 'nouvelle@exemple.test',
            'firstName' => 'Camille',
            'lastName' => 'Dupont',
            'plainPassword' => ['first' => self::MOT_DE_PASSE, 'second' => self::MOT_DE_PASSE],
            'agreeTerms' => '1',
        ], $surcharge);
        $champs = array_filter($champs, static fn ($v) => null !== $v);

        $this->postWithCsrf($this->client, '/inscription', ['registration_form' => $champs + ['_token' => 'csrf-token']], $server);
    }

    private function utilisateurEnBase(string $email): ?User
    {
        return self::getContainer()->get('doctrine')->getManager()->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    public function testPageInscription(): void
    {
        $this->client->request('GET', '/inscription');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form input[name="registration_form[email]"]');
    }

    public function testInscriptionValide(): void
    {
        $this->soumettre();

        self::assertResponseRedirects();
        self::assertNotNull($this->utilisateurEnBase('nouvelle@exemple.test'), 'Le compte doit être créé en base.');
        $this->client->request('GET', '/compte');
        self::assertResponseIsSuccessful('L\'utilisateur doit être connecté automatiquement.');
        self::assertSelectorTextContains('.account-nav__user', 'Bonjour Camille');
    }

    public function testInscriptionAfficheLeMessageDeBienvenue(): void
    {
        $this->soumettre();

        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash--success', 'Bienvenue Camille');
    }

    public function testEmailDejaPris(): void
    {
        UserFactory::createOne(['email' => 'nouvelle@exemple.test']);

        $this->soumettre();

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Un compte existe déjà avec cette adresse email.');
    }

    public function testMotsDePasseDifferents(): void
    {
        $this->soumettre(['plainPassword' => ['first' => self::MOT_DE_PASSE, 'second' => 'Autre-Mot-De-Passe-99!']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Les deux mots de passe doivent être identiques.');
        self::assertNull($this->utilisateurEnBase('nouvelle@exemple.test'));
    }

    public function testMotDePasseTropCourt(): void
    {
        $this->soumettre(['plainPassword' => ['first' => 'Court-1!', 'second' => 'Court-1!']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le mot de passe doit contenir au moins 12 caractères.');
    }

    public function testMotDePasseFaible(): void
    {
        $this->soumettre(['plainPassword' => ['first' => 'aaaaaaaaaaaaaaaa', 'second' => 'aaaaaaaaaaaaaaaa']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Ce mot de passe est trop faible');
    }

    public function testConditionsNonAcceptees(): void
    {
        $this->soumettre(['agreeTerms' => null]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Vous devez accepter les conditions générales.');
        self::assertNull($this->utilisateurEnBase('nouvelle@exemple.test'));
    }

    public function testInscriptionSansJetonValideEstRejetee(): void
    {
        $this->client->request('POST', '/inscription', ['registration_form' => [
            'email' => 'nouvelle@exemple.test',
            'firstName' => 'Camille',
            'lastName' => 'Dupont',
            'plainPassword' => ['first' => self::MOT_DE_PASSE, 'second' => self::MOT_DE_PASSE],
            'agreeTerms' => '1',
            '_token' => 'jeton-falsifie',
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->utilisateurEnBase('nouvelle@exemple.test'), 'Aucun compte sans jeton CSRF valide.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nomsValides(): iterable
    {
        yield 'composé' => ['Jean-Luc'];
        yield 'apostrophe' => ['D\'Arcy'];
        yield 'tréma' => ['Zoë'];
        yield 'avec espace' => ['De La Cruz'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('nomsValides')]
    public function testNomsLegitimesAcceptes(string $nom): void
    {
        $this->soumettre(['firstName' => $nom, 'lastName' => $nom]);

        self::assertResponseRedirects();
        $user = $this->utilisateurEnBase('nouvelle@exemple.test');
        self::assertNotNull($user, \sprintf('Le nom « %s » doit être accepté.', $nom));
        self::assertSame($nom, $user->getFirstName());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nomsInvalides(): iterable
    {
        yield 'url' => ['http://x.y'];
        yield 'balise' => ['<b>'];
        yield 'chiffres' => ['Jean2'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('nomsInvalides')]
    public function testNomsSuspectsRefuses(string $nom): void
    {
        $this->soumettre(['firstName' => $nom]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le prénom ne peut contenir que des lettres');
        self::assertNull($this->utilisateurEnBase('nouvelle@exemple.test'));

        $this->soumettre(['lastName' => $nom]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le nom ne peut contenir que des lettres');
    }

    public function testLimiteurInscriptionRepond429(): void
    {
        // Limiteur de test (limite 1000) : on épuise le quota d'une IP dédiée avec une fabrique équivalente
        // (même identifiant, même stockage), sans toucher à la configuration.
        $ip = '10.'.random_int(1, 254).'.'.random_int(1, 254).'.'.random_int(1, 254);
        $factory = new \Symfony\Component\RateLimiter\RateLimiterFactory(
            ['id' => 'registration', 'policy' => 'sliding_window', 'limit' => 1000, 'interval' => '1 hour'],
            new \Symfony\Component\RateLimiter\Storage\CacheStorage(self::getContainer()->get('cache.rate_limiter')),
        );
        $factory->create($ip)->consume(1000);

        $this->soumettre([], ['REMOTE_ADDR' => $ip]);

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('[role="alert"]', 'Trop de tentatives d\'inscription, réessayez plus tard.');
        self::assertNull($this->utilisateurEnBase('nouvelle@exemple.test'), 'Aucun compte ne doit être créé quand le quota est dépassé.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function emailsDeDemo(): iterable
    {
        yield 'minuscules' => ['intrus@demo.test'];
        yield 'majuscules' => ['INTRUS@DEMO.TEST'];
        yield 'comptes existants de démo' => ['admin@demo.test'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('emailsDeDemo')]
    public function testInscriptionEnDemoTestRefusee(string $email): void
    {
        $this->soumettre(['email' => $email]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'réservées aux comptes de démonstration');
        self::assertNull($this->utilisateurEnBase($email), 'Aucun compte en @demo.test ne doit être créé par l\'inscription.');
    }

    public function testUneAdresseSimilaireNonDemoResteAcceptee(): void
    {
        $this->soumettre(['email' => 'client@demo.test.exemple.org']);

        self::assertResponseRedirects();
        self::assertNotNull($this->utilisateurEnBase('client@demo.test.exemple.org'));
    }

    public function testInscriptionEnvoieUnEmailDeVerificationAvecLienSigne(): void
    {
        $this->soumettre();

        self::assertResponseRedirects();
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'To', 'nouvelle@exemple.test');
        self::assertEmailSubjectContains($email, 'Confirmez votre adresse email');
        self::assertMatchesRegularExpression(
            '#http://localhost/verification-email\?\S*signature=\S+#',
            (string) $email->getTextBody(),
            'L\'email doit contenir un lien signé.',
        );
        self::assertFalse($this->utilisateurEnBase('nouvelle@exemple.test')->isVerified(), 'Le compte démarre non vérifié.');
    }

    public function testLeCorpsDeLEmailNeReprendPasLeNomSaisi(): void
    {
        $this->soumettre(['firstName' => 'Jean-Luc', 'lastName' => 'Picard']);

        $email = self::getMailerMessage();
        self::assertStringNotContainsString('Jean-Luc', (string) $email->getTextBody());
        self::assertStringNotContainsString('Picard', (string) $email->getHtmlBody());
    }

    public function testCourseSurEmailDejaPrisAfficheErreurSurLeChamp(): void
    {
        // Simule la course : la validation (UniqueEntity) passe, puis un compte concurrent est inséré
        // juste avant l'écriture ; la contrainte SQL fait échouer le flush.
        /** @var \Doctrine\ORM\EntityManagerInterface $em */
        $em = self::getContainer()->get('doctrine')->getManager();
        $em->getEventManager()->addEventListener(\Doctrine\ORM\Events::prePersist, new class($em->getConnection()) {
            public function __construct(private readonly \Doctrine\DBAL\Connection $connection)
            {
            }

            public function prePersist(): void
            {
                $this->connection->insert('app_user', [
                    'id' => \Symfony\Component\Uid\Uuid::v7()->toBinary(),
                    'email' => 'nouvelle@exemple.test',
                    'roles' => '[]',
                    'password' => 'x',
                    'first_name' => 'Concurrent',
                    'last_name' => 'Concurrent',
                    'created_at' => '2026-12-07 10:00:00',
                    'updated_at' => '2026-12-07 10:00:00',
                ]);
            }
        });

        $this->soumettre();

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Un compte existe déjà avec cette adresse email.');
    }
}
