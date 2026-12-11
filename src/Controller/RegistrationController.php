<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\RegistrationData;
use App\Exception\EmailAlreadyUsedException;
use App\Form\RegistrationFormType;
use App\Service\UserRegistration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    public function __construct(
        private readonly UserRegistration $userRegistration,
        private readonly Security $security,
        #[Autowire(service: 'limiter.registration')]
        private readonly RateLimiterFactoryInterface $registrationLimiter,
    ) {
    }

    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_account');
        }

        $form = $this->createForm(RegistrationFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            // Un jeton par soumission et par IP ; refus : le formulaire n'est pas traité.
            $limit = $this->registrationLimiter->create($request->getClientIp())->consume();
            if (!$limit->isAccepted()) {
                return $this->render('registration/register.html.twig', [
                    'form' => $this->createForm(RegistrationFormType::class),
                    'rate_limit_message' => 'Trop de tentatives d\'inscription, réessayez plus tard.',
                ], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
            }

            if ($form->isValid()) {
                /** @var RegistrationData $data */
                $data = $form->getData();

                try {
                    $user = $this->userRegistration->register($data);
                } catch (EmailAlreadyUsedException) {
                    $form->get('email')->addError(new FormError('Un compte existe déjà avec cette adresse email.'));

                    return $this->render('registration/register.html.twig', [
                        'form' => $form,
                    ], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
                }

                $this->addFlash('success', \sprintf('Bienvenue %s, votre compte a bien été créé. Un email de confirmation vous a été envoyé : confirmez votre adresse pour pouvoir commander.', $user->getFirstName()));

                return $this->security->login($user, 'form_login', 'main') ?? $this->redirectToRoute('app_account');
            }
        }

        return $this->render('registration/register.html.twig', [
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
