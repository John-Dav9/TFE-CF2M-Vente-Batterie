<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\User;
use App\Factory\UserFactory;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

final class AdminUserTest extends AdminWebTestCase
{
    public function testEditionDuPrenomEtDuNom(): void
    {
        $this->connecterAdmin();
        $client = UserFactory::createOne(['firstName' => 'Ancien', 'lastName' => 'Nom']);

        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$client->getId().'/edit');
        $form = $crawler->filter('form[name="User"]')->form(['User[firstName]' => 'Nouveau', 'User[lastName]' => 'Patronyme']);
        $this->client->submit($form);

        self::assertResponseRedirects();
        $relu = $this->relire(User::class, $client->getId());
        self::assertSame('Nouveau', $relu->getFirstName());
        self::assertSame('Patronyme', $relu->getLastName());
        self::assertFalse($relu->isAdmin(), 'Le rôle ne doit pas changer sans case cochée.');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function nomsRefusesEnBackOffice(): iterable
    {
        yield 'prénom avec balise' => ['User[firstName]', '<script>alert(1)</script>'];
        yield 'prénom avec url' => ['User[firstName]', 'http://x.y'];
        yield 'nom avec chiffres' => ['User[lastName]', 'Dupont2'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('nomsRefusesEnBackOffice')]
    public function testLeNomSuspectEstRefuseEnEdition(string $champ, string $valeur): void
    {
        $this->connecterAdmin();
        $client = UserFactory::createOne(['firstName' => 'Ancien', 'lastName' => 'Nom']);

        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$client->getId().'/edit');
        $form = $crawler->filter('form[name="User"]')->form([$champ => $valeur]);
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422, 'Un nom ne respectant pas la regex doit être refusé aussi en back-office.');
        $relu = $this->relire(User::class, $client->getId());
        self::assertSame('Ancien', $relu->getFirstName());
        self::assertSame('Nom', $relu->getLastName());
    }

    public function testPromotionDUnAutreUtilisateur(): void
    {
        $this->connecterAdmin();
        $client = UserFactory::createOne();

        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$client->getId().'/edit');
        $form = $crawler->filter('form[name="User"]')->form();
        $champ = $form['User[admin]'];
        \assert($champ instanceof ChoiceFormField);
        $champ->tick();
        $this->client->submit($form);

        self::assertResponseRedirects();
        self::assertTrue($this->relire(User::class, $client->getId())->isAdmin(), 'L\'utilisateur doit devenir administrateur.');
    }

    public function testRetraitDuRoleAdminAUnAutreAdministrateur(): void
    {
        $this->connecterAdmin();
        $autre = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);

        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$autre->getId().'/edit');
        $form = $crawler->filter('form[name="User"]')->form();
        $champ = $form['User[admin]'];
        \assert($champ instanceof ChoiceFormField);
        $champ->untick();
        $this->client->submit($form);

        self::assertResponseRedirects();
        self::assertFalse($this->relire(User::class, $autre->getId())->isAdmin());
    }

    public function testChampAdminDesactiveSurSaPropreFiche(): void
    {
        $admin = $this->connecterAdmin();

        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$admin->getId().'/edit');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('input[name="User[admin]"][disabled]'), 'La case « Administrateur » doit être désactivée sur sa propre fiche.');
    }

    public function testAutoRetrogradationNeutraliseeParPostForge(): void
    {
        $admin = $this->connecterAdmin();

        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$admin->getId().'/edit');
        $form = $crawler->filter('form[name="User"]')->form();
        $valeurs = $form->getPhpValues();
        // POST forgé : on tente d'envoyer le champ désactivé, puis de l'omettre.
        $valeurs['User']['admin'] = '0';
        $valeurs['User']['firstName'] = 'Modifié';
        $this->client->request('POST', $form->getUri(), $valeurs);

        $relu = $this->relire(User::class, $admin->getId());
        self::assertTrue($relu->isAdmin(), 'L\'administrateur ne doit pas pouvoir se rétrograder (POST forgé).');
        self::assertContains('ROLE_ADMIN', $relu->getRoles());

        unset($valeurs['User']['admin']);
        $this->client->request('POST', $form->getUri(), $valeurs);
        self::assertTrue($this->relire(User::class, $admin->getId())->isAdmin(), 'L\'omission du champ ne doit pas retirer le rôle.');
    }

    public function testCreationEtSuppressionInterditesEn403(): void
    {
        $this->connecterAdmin();
        $client = UserFactory::createOne();

        $this->client->request('GET', '/admin/utilisateurs/new');
        self::assertResponseStatusCodeSame(403, 'La création d\'utilisateur est désactivée.');

        $this->client->request('POST', '/admin/utilisateurs/'.$client->getId().'/delete', ['token' => 'x']);
        self::assertResponseStatusCodeSame(403, 'La suppression d\'utilisateur est désactivée.');
        self::assertNotNull($this->relire(User::class, $client->getId()));
    }

    public function testLeMotDePasseNEstJamaisAffiche(): void
    {
        $admin = $this->connecterAdmin();

        $this->client->request('GET', '/admin/utilisateurs/'.$admin->getId());

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString($admin->getPassword(), (string) $this->client->getResponse()->getContent(), 'Le hash du mot de passe ne doit pas apparaître.');
    }
}
