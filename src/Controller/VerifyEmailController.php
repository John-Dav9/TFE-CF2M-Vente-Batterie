<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Security\EmailVerifier;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerException;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;

final class VerifyEmailController extends AbstractController
{
    public function __construct(
        private readonly EmailVerifier $emailVerifier,
        #[Autowire(service: 'limiter.verification_email')]
        private readonly RateLimiterFactoryInterface $verificationEmailLimiter,
    ) {
    }

    // Public : le lien peut être ouvert sans session (autre appareil). La signature est la seule preuve.
    #[Route('/verification-email', name: 'app_verify_email', methods: ['GET'])]
    public function verify(Request $request): Response
    {
        try {
            $this->emailVerifier->handleEmailConfirmation($request);
        } catch (VerifyEmailExceptionInterface) {
            // Message unique : ne distingue ni lien altéré, ni expiré, ni compte inconnu.
            $this->addFlash('error', 'Ce lien de confirmation est invalide ou a expiré. Connectez-vous pour en demander un nouveau.');

            return $this->redirectToRoute(null !== $this->getUser() ? 'app_verify_email_pending' : 'app_login');
        }

        $this->addFlash('success', 'Votre adresse email est confirmée : vous pouvez commander.');

        return $this->redirectToRoute(null !== $this->getUser() ? 'app_account' : 'app_login');
    }

    #[Route('/compte/verification', name: 'app_verify_email_pending', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function pending(#[CurrentUser] User $user): Response
    {
        if ($user->isVerified()) {
            return $this->redirectToRoute('app_account');
        }

        return $this->render('registration/verify_pending.html.twig');
    }

    #[Route('/compte/verification/renvoyer', name: 'app_verify_email_resend', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function resend(Request $request, #[CurrentUser] User $user): Response
    {
        // Contrôle manuel : #[IsCsrfTokenValid] redirigerait vers la connexion au lieu de répondre 403.
        if (!$this->isCsrfTokenValid('submit', $request->getPayload()->getString('_token'))) {
            throw new AccessDeniedHttpException('Jeton CSRF invalide.');
        }

        if ($user->isVerified()) {
            return $this->redirectToRoute('app_account', status: Response::HTTP_SEE_OTHER);
        }

        $limit = $this->verificationEmailLimiter->create($user->getId()->toRfc4122().'|'.$request->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            return $this->render('registration/verify_pending.html.twig', [
                'rate_limit_message' => 'Trop de demandes d\'envoi, réessayez plus tard.',
            ], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
        }

        try {
            $this->emailVerifier->sendEmailConfirmation($user);
            $this->addFlash('success', 'Un nouvel email de confirmation vient de vous être envoyé.');
        } catch (MailerException|MessengerException) {
            $this->addFlash('error', 'L\'email n\'a pas pu être envoyé, réessayez dans quelques instants.');
        }

        return $this->redirectToRoute('app_verify_email_pending', status: Response::HTTP_SEE_OTHER);
    }
}
