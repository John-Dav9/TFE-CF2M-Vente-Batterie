<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\User;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Base des tests du back-office : un seul KernelBrowser (sinon la session est perdue), base remise à zéro.
 */
abstract class AdminWebTestCase extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /**
     * @param array<string, mixed> $attributs
     */
    protected function connecterAdmin(array $attributs = []): User
    {
        $admin = UserFactory::createOne($attributs + ['roles' => ['ROLE_ADMIN']]);
        $this->client->loginUser($admin);

        return $admin;
    }

    protected function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * Relit une entité depuis la base (identity map vidée).
     *
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return T|null
     */
    protected function relire(string $classe, mixed $id): ?object
    {
        $em = $this->entityManager();
        $em->clear();

        return $em->find($classe, $id);
    }
}
