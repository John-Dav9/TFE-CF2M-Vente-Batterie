<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use App\Security\Attribute\RequireVerifiedEmail;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Redirige vers « vérifiez votre email » un utilisateur connecté mais non vérifié qui atteint
 * une action portant #[RequireVerifiedEmail] (seule la commande est bloquée, ADR 0005).
 * Un visiteur anonyme est laissé au pare-feu (access_control).
 */
#[AsEventListener(event: 'kernel.controller_arguments')]
final class RequireVerifiedEmailListener
{
    public function __construct(
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function __invoke(ControllerArgumentsEvent $event): void
    {
        if ([] === $event->getAttributes(RequireVerifiedEmail::class)) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User || $user->isVerified()) {
            return;
        }

        $response = new RedirectResponse($this->urlGenerator->generate('app_verify_email_pending'), 303);
        $event->setController(static fn (): RedirectResponse => $response, []);
    }
}
