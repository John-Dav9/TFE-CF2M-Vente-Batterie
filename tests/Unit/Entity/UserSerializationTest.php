<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class UserSerializationTest extends TestCase
{
    private const EMPREINTE = '$2y$13$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ0123456';

    public function testLaFormeSerialiseeNeContientPasLEmpreinteDuMotDePasse(): void
    {
        $user = (new User('claire@test.local', 'Claire', 'Martin'))->setPassword(self::EMPREINTE);

        $serialise = serialize($user);

        self::assertStringNotContainsString(self::EMPREINTE, $serialise, 'L\'empreinte du mot de passe ne doit jamais être écrite en session.');
        self::assertStringContainsString(hash('crc32c', self::EMPREINTE), $serialise, 'Seule l\'empreinte crc32c du mot de passe est conservée.');
    }

    public function testLEmpreinteCrc32cChangeQuandLeMotDePasseChange(): void
    {
        $a = (new User('claire@test.local', 'Claire', 'Martin'))->setPassword('hash-a');
        $b = (new User('claire@test.local', 'Claire', 'Martin'))->setPassword('hash-b');

        $donneesA = $a->__serialize();
        $donneesB = $b->__serialize();
        $cle = "\0".User::class."\0password";

        self::assertNotSame($donneesA[$cle], $donneesB[$cle], 'Deux mots de passe distincts doivent donner deux empreintes distinctes.');
        self::assertSame('hash-a', $a->getPassword(), 'La sérialisation ne doit pas modifier l\'objet.');
    }

    public function testLesAutresDonneesDeLUtilisateurSontConservees(): void
    {
        $user = (new User('claire@test.local', 'Claire', 'Martin'))->setPassword('x')->setRoles(['ROLE_ADMIN']);

        $restaure = unserialize(serialize($user));

        self::assertInstanceOf(User::class, $restaure);
        self::assertSame('claire@test.local', $restaure->getUserIdentifier());
        self::assertSame($user->getId()->toRfc4122(), $restaure->getId()->toRfc4122());
        self::assertContains('ROLE_ADMIN', $restaure->getRoles());
    }
}
