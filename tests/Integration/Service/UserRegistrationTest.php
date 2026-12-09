<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Dto\RegistrationData;
use App\Entity\User;
use App\Exception\EmailAlreadyUsedException;
use App\Factory\UserFactory;
use App\Service\UserRegistration;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class UserRegistrationTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function inscrire(string $email = 'nouveau@demo.test', string $motDePasse = 'Un-Mot-De-Passe-Solide-42!'): User
    {
        $data = new RegistrationData();
        $data->email = $email;
        $data->firstName = 'Camille';
        $data->lastName = 'Dupont';
        $data->plainPassword = $motDePasse;
        $data->agreeTerms = true;

        return self::getContainer()->get(UserRegistration::class)->register($data);
    }

    public function testLeMotDePasseEstHacheEtVerifiable(): void
    {
        self::bootKernel();
        $user = $this->inscrire();

        self::assertNotSame('Un-Mot-De-Passe-Solide-42!', $user->getPassword(), 'Le mot de passe ne doit jamais être stocké en clair.');
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($user, 'Un-Mot-De-Passe-Solide-42!'), 'Le haché doit valider le bon mot de passe.');
        self::assertFalse($hasher->isPasswordValid($user, 'autre-mot-de-passe'), 'Le haché doit refuser un mauvais mot de passe.');
    }

    public function testLeRoleParDefautEstRoleUser(): void
    {
        self::bootKernel();
        $user = $this->inscrire();

        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    public function testLeCompteEstPersisteAvecSesInformations(): void
    {
        self::bootKernel();
        $user = $this->inscrire('persiste@demo.test');

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->clear();
        $relu = $em->getRepository(User::class)->findOneBy(['email' => 'persiste@demo.test']);

        self::assertNotNull($relu, 'Le compte doit exister en base.');
        self::assertSame('Camille', $relu->getFirstName());
        self::assertSame('Dupont', $relu->getLastName());
        self::assertTrue($relu->getId()->equals($user->getId()));
    }

    public function testEmailDejaUtiliseLeveUneException(): void
    {
        self::bootKernel();
        UserFactory::createOne(['email' => 'doublon@demo.test']);

        $data = new RegistrationData();
        $data->email = 'doublon@demo.test';
        $data->firstName = 'Camille';
        $data->lastName = 'Dupont';
        $data->plainPassword = 'Un-Mot-De-Passe-Solide-42!';

        // Appel direct : la validation UniqueEntity est contournée, la contrainte SQL fait foi.
        $this->expectException(EmailAlreadyUsedException::class);
        self::getContainer()->get(UserRegistration::class)->register($data);
    }
}
