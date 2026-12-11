<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\User;
use App\Story\UserStory;

/**
 * L'administrateur de démo (ROLE_ADMIN + ROLE_DEMO) garde l'accès complet au back-office (ADR 0005, lot L6).
 */
final class AdminDemoAccessTest extends AdminWebTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesAdmin(): iterable
    {
        yield 'tableau de bord' => ['/admin'];
        yield 'catégories' => ['/admin/categories'];
        yield 'produits' => ['/admin/produits'];
        yield 'utilisateurs' => ['/admin/utilisateurs'];
        yield 'commandes' => ['/admin/commandes'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pagesAdmin')]
    public function testLAdminDeDemoAccedeATouteLAdministration(string $url): void
    {
        UserStory::load();
        $admin = $this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'admin@demo.test']);
        $this->client->loginUser($admin);

        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful(\sprintf('L\'admin de démo doit accéder à %s.', $url));
    }

    public function testUnClientDeDemoNAccedePasALAdministration(): void
    {
        UserStory::load();
        $claire = $this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'claire@demo.test']);
        $this->client->loginUser($claire);

        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }
}
