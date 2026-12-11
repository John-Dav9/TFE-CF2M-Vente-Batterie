<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use SymfonyCasts\Bundle\ResetPassword\Exception\InvalidResetPasswordTokenException;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * Réinitialisation du mot de passe : demande (réponse identique que le compte existe ou non),
 * validation du jeton, puis changement du mot de passe.
 */
final class PasswordResetService
{
    public function __construct(
        private readonly ResetPasswordHelperInterface $resetPasswordHelper,
        private readonly UserRepository $users,
        private readonly MailerInterface $mailer,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.mailer_from%')]
        private readonly string $from,
    ) {
    }

    /**
     * Envoie le lien si (et seulement si) un compte ordinaire correspond. Ne renvoie rien : l'appelant
     * affiche la même réponse dans tous les cas. Comptes de démo (ROLE_DEMO) ignorés en silence.
     */
    public function request(string $email): void
    {
        $user = $this->users->findOneBy(['email' => mb_strtolower(trim($email))]);
        if (!$user instanceof User || $user->isDemo()) {
            return;
        }

        try {
            $token = $this->resetPasswordHelper->generateResetToken($user);
        } catch (ResetPasswordExceptionInterface) {
            // Déjà demandé dans l'heure (limitation par compte) : même réponse, aucun nouvel email.
            return;
        }

        // Contexte volontairement scalaire : le message Messenger doit rester sérialisable.
        $message = (new TemplatedEmail())
            ->from(new Address($this->from, 'Rythme & Frappe'))
            ->to($user->getEmail())
            ->subject('Réinitialisation de votre mot de passe')
            ->htmlTemplate('emails/reset_password.html.twig')
            ->textTemplate('emails/reset_password.txt.twig')
            ->context([
                'resetUrl' => $this->urlGenerator->generate('app_reset_password', ['token' => $token->getToken()], UrlGeneratorInterface::ABSOLUTE_URL),
                'expiresAt' => \DateTimeImmutable::createFromInterface($token->getExpiresAt()),
            ]);

        try {
            $this->mailer->send($message);
        } catch (MailerException|MessengerException $exception) {
            // Relais indisponible : la demande inutilisable est retirée pour ne pas bloquer une nouvelle tentative.
            $this->resetPasswordHelper->removeResetRequest($token->getToken());
            $this->logger->warning('Email de réinitialisation non envoyé.', ['exception' => $exception]);
        }
    }

    /**
     * @throws ResetPasswordExceptionInterface jeton invalide, expiré ou compte non réinitialisable
     */
    public function validate(string $token): User
    {
        $user = $this->resetPasswordHelper->validateTokenAndFetchUser($token);
        if (!$user instanceof User || $user->isDemo()) {
            throw new InvalidResetPasswordTokenException();
        }

        return $user;
    }

    /**
     * Change le mot de passe, consomme le jeton (usage unique) et marque l'email vérifié : la réception
     * du lien prouve la possession de la boîte. Les sessions et « se souvenir de moi » existants sont
     * invalidés par le changement d'empreinte du mot de passe.
     */
    public function reset(string $token, User $user, string $plainPassword): void
    {
        $this->resetPasswordHelper->removeResetRequest($token);

        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
        $user->markEmailVerified();
        $this->entityManager->flush();
    }

    public function getTokenLifetimeInMinutes(): int
    {
        return intdiv($this->resetPasswordHelper->getTokenLifetime(), 60);
    }
}
