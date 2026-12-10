<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * À la fin des transitions « ship » et « refund » : pose la date d'expédition ou de remboursement.
 * Priorité haute : les emails (priorité basse) affichent cette date.
 */
final class OrderTransitionTimestampSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.order_process.completed.ship' => ['onShipped', 100],
            'workflow.order_process.completed.refund' => ['onRefunded', 100],
        ];
    }

    public function onShipped(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if ($order instanceof Order) {
            $order->markShippedAt(\DateTimeImmutable::createFromInterface($this->clock->now()));
        }
    }

    public function onRefunded(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if ($order instanceof Order) {
            $order->markRefundedAt(\DateTimeImmutable::createFromInterface($this->clock->now()));
        }
    }
}
