<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Limite les écritures (POST) du back-office par utilisateur et IP (limiteur « admin_write »,
 * ADR 0005, décision 7) : freine un script de saccage sans restreindre aucune action.
 */
final class AdminWriteRateLimitSubscriber implements EventSubscriberInterface
{
    public function __construct(
        #[Autowire(service: 'limiter.admin_write')]
        private readonly RateLimiterFactoryInterface $adminWriteLimiter,
        private readonly Security $security,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Après le pare-feu (priorité 8) : l'utilisateur est connu.
        return [KernelEvents::REQUEST => ['onRequest', 4]];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || !$request->isMethod('POST') || !str_starts_with($request->getPathInfo(), '/admin')) {
            return;
        }

        $user = $this->security->getUser();
        $key = ($user?->getUserIdentifier() ?? 'anonyme').'|'.($request->getClientIp() ?? 'inconnue');

        $limit = $this->adminWriteLimiter->create($key)->consume();
        if ($limit->isAccepted()) {
            return;
        }

        $retryAfter = $limit->getRetryAfter()->getTimestamp() - time();
        $event->setResponse(new Response(
            'Trop de modifications en peu de temps : réessayez dans quelques minutes.',
            Response::HTTP_TOO_MANY_REQUESTS,
            ['Content-Type' => 'text/plain; charset=UTF-8', 'Retry-After' => (string) max(1, $retryAfter)],
        ));
    }
}
