<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Service\AuditAuthor;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Journalise (canal « audit ») chaque transition de commande : référence, transition, états d'origine et
 * d'arrivée, auteur (UUID ou « système »). Aucune donnée personnelle en clair (ADR 0005, décision 4).
 */
final class OrderAuditSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly LoggerInterface $auditLogger,
        private readonly AuditAuthor $author,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return ['workflow.order_process.completed' => 'onCompleted'];
    }

    public function onCompleted(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        $transition = $event->getTransition();

        $this->auditLogger->info('Transition de commande.', [
            'order' => $order->getReference(),
            'transition' => $transition?->getName(),
            'from' => $transition?->getFroms(),
            'to' => $transition?->getTos(),
            'author' => $this->author->current(),
        ]);
    }
}
