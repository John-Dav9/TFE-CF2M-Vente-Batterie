<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Uid\Uuid;
use SymfonyCasts\Bundle\VerifyEmail\Exception\InvalidSignatureException;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * Vérification de l'adresse email par lien signé (valable 1 h), envoyé via Messenger.
 * Le contenu de l'email ne reprend aucune donnée saisie par un tiers (ni prénom, ni nom).
 */
final class EmailVerifier
{
    public const ROUTE = 'app_verify_email';

    public function __construct(
        private readonly VerifyEmailHelperInterface $verifyEmailHelper,
        private readonly MailerInterface $mailer,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $users,
        #[Autowire('%app.mailer_from%')]
        private readonly string $from,
    ) {
    }

    public function sendEmailConfirmation(User $user): void
    {
        $signature = $this->verifyEmailHelper->generateSignature(
            self::ROUTE,
            $user->getId()->toRfc4122(),
            $user->getEmail(),
            ['id' => $user->getId()->toRfc4122()],
        );

        // Contexte volontairement scalaire : le message Messenger doit rester sérialisable.
        $email = (new TemplatedEmail())
            ->from(new Address($this->from, 'Rythme & Frappe'))
            ->to($user->getEmail())
            ->subject('Confirmez votre adresse email')
            ->htmlTemplate('emails/verify_email.html.twig')
            ->textTemplate('emails/verify_email.txt.twig')
            ->context([
                'signedUrl' => $signature->getSignedUrl(),
                'expiresAt' => \DateTimeImmutable::createFromInterface($signature->getExpiresAt()),
            ]);

        $this->mailer->send($email);
    }

    /**
     * Valide le lien de la requête SANS exiger de session : le lien peut être ouvert sur un autre appareil.
     * Idempotent (un compte déjà vérifié reste vérifié).
     *
     * @throws VerifyEmailExceptionInterface lien altéré, expiré, ou compte inconnu (même erreur pour ne rien révéler)
     */
    public function handleEmailConfirmation(Request $request): User
    {
        $id = $request->query->getString('id');
        $user = Uuid::isValid($id) ? $this->users->find(Uuid::fromString($id)) : null;
        if (!$user instanceof User) {
            throw new InvalidSignatureException();
        }

        $this->verifyEmailHelper->validateEmailConfirmationFromRequest($request, $user->getId()->toRfc4122(), $user->getEmail());

        if (!$user->isVerified()) {
            $user->markEmailVerified();
            $this->entityManager->flush();
        }

        return $user;
    }
}
