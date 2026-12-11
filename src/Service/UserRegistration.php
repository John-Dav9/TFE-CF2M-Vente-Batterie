<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\RegistrationData;
use App\Entity\User;
use App\Exception\EmailAlreadyUsedException;
use App\Security\EmailVerifier;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerException;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Création d'un compte client : hachage du mot de passe, persistance puis envoi du lien de vérification de l'email.
 */
final class UserRegistration
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EmailVerifier $emailVerifier,
        private readonly LoggerInterface $logger,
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

        // Un relais indisponible ne doit pas faire échouer l'inscription : le renvoi reste possible depuis le compte.
        try {
            $this->emailVerifier->sendEmailConfirmation($user);
        } catch (MailerException|MessengerException $exception) {
            $this->logger->warning('Email de vérification non envoyé à l\'inscription.', ['exception' => $exception]);
        }

        return $user;
    }
}
