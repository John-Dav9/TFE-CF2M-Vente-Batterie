<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ResetPasswordData;
use App\Dto\ResetPasswordRequestData;
use App\Form\ResetPasswordFormType;
use App\Form\ResetPasswordRequestFormType;
use App\Service\PasswordResetService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use SymfonyCasts\Bundle\ResetPassword\Controller\ResetPasswordControllerTrait;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;

final class ResetPasswordController extends AbstractController
{
    use ResetPasswordControllerTrait;

    public function __construct(
        private readonly PasswordResetService $passwordReset,
        #[Autowire(service: 'limiter.password_reset')]
        private readonly RateLimiterFactoryInterface $passwordResetLimiter,
    ) {
    }

    #[Route('/mot-de-passe-oublie', name: 'app_forgot_password_request', methods: ['GET', 'POST'])]
    public function request(Request $request): Response
    {
        $form = $this->createForm(ResetPasswordRequestFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            // Un jeton par soumission et par IP ; refus : le formulaire n'est pas traité.
            $limit = $this->passwordResetLimiter->create($request->getClientIp())->consume();
            if (!$limit->isAccepted()) {
                return $this->render('reset_password/request.html.twig', [
                    'form' => $this->createForm(ResetPasswordRequestFormType::class),
                    'rate_limit_message' => 'Trop de demandes, réessayez plus tard.',
                ], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
            }

            if ($form->isValid()) {
                /** @var ResetPasswordRequestData $data */
                $data = $form->getData();
                $this->passwordReset->request((string) $data->email);

                // Même réponse que le compte existe ou non (énumération de comptes).
                return $this->redirectToRoute('app_check_email', status: Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('reset_password/request.html.twig', [
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/mot-de-passe-oublie/email-envoye', name: 'app_check_email', methods: ['GET'])]
    public function checkEmail(): Response
    {
        return $this->render('reset_password/check_email.html.twig', [
            'lifetime_in_minutes' => $this->passwordReset->getTokenLifetimeInMinutes(),
        ]);
    }

    #[Route('/mot-de-passe-oublie/reinitialiser/{token}', name: 'app_reset_password', methods: ['GET', 'POST'])]
    public function reset(Request $request, ?string $token = null): Response
    {
        if (null !== $token) {
            // Le jeton quitte l'URL (journaux, en-tête Referer) : conservé en session puis redirection.
            $this->storeTokenInSession($token);

            return $this->redirectToRoute('app_reset_password');
        }

        $token = $this->getTokenFromSession();
        if (null === $token) {
            throw $this->createNotFoundException('Aucun jeton de réinitialisation trouvé.');
        }

        try {
            $user = $this->passwordReset->validate($token);
        } catch (ResetPasswordExceptionInterface) {
            $this->cleanSessionAfterReset();
            $this->addFlash('error', 'Ce lien de réinitialisation est invalide ou a expiré. Faites une nouvelle demande.');

            return $this->redirectToRoute('app_forgot_password_request');
        }

        $form = $this->createForm(ResetPasswordFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var ResetPasswordData $data */
            $data = $form->getData();
            $this->passwordReset->reset($token, $user, (string) $data->plainPassword);
            $this->cleanSessionAfterReset();
            $this->addFlash('success', 'Votre mot de passe a été modifié : vous pouvez vous connecter.');

            return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('reset_password/reset.html.twig', [
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
