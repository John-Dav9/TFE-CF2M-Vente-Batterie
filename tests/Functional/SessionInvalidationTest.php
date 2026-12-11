<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Non-régression de User::__serialize() : la session reste valide tant que le mot de passe ne change pas
 * et devient invalide dès que l'empreinte en base change.
 */
final class SessionInvalidationTest extends WebTestCase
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

    private function connecter(): User
    {
        $user = UserFactory::createOne(['email' => 'session@test.local', 'password' => self::MOT_DE_PASSE]);
        $ip = '10.'.random_int(1, 254).'.'.random_int(1, 254).'.'.random_int(1, 254);
        $this->postWithCsrf($this->client, '/connexion', ['_username' => 'session@test.local', '_password' => self::MOT_DE_PASSE], ['REMOTE_ADDR' => $ip]);
        self::assertResponseRedirects('/', null, 'La connexion doit réussir.');

        return $user;
    }

    public function testLaSessionResteValideSurLaRequeteSuivante(): void
    {
        $this->connecter();

        $this->client->request('GET', '/compte');
        self::assertResponseIsSuccessful('La session doit rester valide : l\'empreinte sérialisée est comparée à celle recalculée.');

        $this->client->request('GET', '/compte');
        self::assertResponseIsSuccessful('La session doit rester valide sur plusieurs requêtes.');
    }

    public function testUnChangementDeMotDePasseEnBaseInvalideLaSession(): void
    {
        $user = $this->connecter();
        $this->client->request('GET', '/compte');
        self::assertResponseIsSuccessful();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->createQuery('UPDATE '.User::class.' u SET u.password = :p WHERE u.id = :id')
            ->setParameter('p', 'nouvelle-empreinte-differente')
            ->setParameter('id', $user->getId(), 'uuid')
            ->execute();

        $this->client->request('GET', '/compte');
        self::assertResponseRedirects('/connexion', null, 'Après changement de l\'empreinte en base, la session doit être invalidée.');
    }
}
