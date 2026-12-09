<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * À la fin de la transition « pay » : décrémente le stock et date le paiement.
 * S'exécute dans la transaction de PaymentService (verrous déjà posés), avant l'email.
 */
final class OrderPaidStockSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return ['workflow.order_process.completed.pay' => ['onPaid', 100]];
    }

    public function onPaid(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        foreach ($order->getItems() as $item) {
            // Produit supprimé (SET NULL) : déjà écarté par PaymentService avant la transition.
            $item->getProduct()?->decreaseStock($item->getQuantity());
        }

        $order->markPaidAt(\DateTimeImmutable::createFromInterface($this->clock->now()));
    }
}
