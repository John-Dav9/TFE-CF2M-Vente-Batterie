<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\RegistrationData;
use App\Entity\User;
use App\Exception\EmailAlreadyUsedException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Création d'un compte client : hachage du mot de passe puis persistance.
 */
final class UserRegistration
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function register(RegistrationData $data): User
    {
        $user = new User((string) $data->email, (string) $data->firstName, (string) $data->lastName);
        $user->setPassword($this->passwordHasher->hashPassword($user, (string) $data->plainPassword));

        try {
            $this->entityManager->persist($user);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            throw new EmailAlreadyUsedException((string) $data->email, $exception);
        }

        return $user;
    }
}
