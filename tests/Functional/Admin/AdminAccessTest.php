<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;

final class AdminAccessTest extends AdminWebTestCase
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

    #[DataProvider('pagesAdmin')]
    public function testAnonymeEstRedirigeVersLaConnexion(string $url): void
    {
        $this->client->request('GET', $url);

        self::assertResponseRedirects('/connexion', null, 'Un anonyme doit être renvoyé vers la connexion.');
    }

    #[DataProvider('pagesAdmin')]
    public function testUtilisateurSimpleReçoit403(string $url): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', $url);

        self::assertResponseStatusCodeSame(403, 'Un ROLE_USER ne doit pas accéder au back-office.');
    }

    #[DataProvider('pagesAdmin')]
    public function testAdministrateurAccedeALaPage(string $url): void
    {
        $this->connecterAdmin();

        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful('Un administrateur doit accéder à la page.');
    }

    public function testLienAdministrationVisibleSeulementPourUnAdmin(): void
    {
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('a[href="/admin"]', 'Le lien ne doit pas apparaître pour un anonyme.');

        $this->client->loginUser(UserFactory::createOne());
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('a[href="/admin"]', 'Le lien ne doit pas apparaître pour un simple client.');

        $this->connecterAdmin();
        $this->client->request('GET', '/');
        self::assertSelectorExists('a[href="/admin"]', 'Le lien doit apparaître pour un administrateur.');
        self::assertSelectorTextContains('a[href="/admin"]', 'Administration');
    }
}
