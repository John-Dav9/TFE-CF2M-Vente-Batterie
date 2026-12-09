<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Enum\ShippingCountry;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * Garde de la transition « checkout » : une commande ne passe en attente de paiement
 * que si elle est complète (lignes, adresse dans un pays livré, total non nul).
 */
final class OrderCheckoutGuardSubscriber implements EventSubscriberInterface
{
    public const CODE_NO_ITEMS = 'order_checkout_no_items';
    public const CODE_NO_ADDRESS = 'order_checkout_no_address';
    public const CODE_COUNTRY_NOT_SERVED = 'order_checkout_country_not_served';
    public const CODE_ZERO_TOTAL = 'order_checkout_zero_total';

    public static function getSubscribedEvents(): array
    {
        return ['workflow.order_process.guard.checkout' => 'onGuardCheckout'];
    }

    public function onGuardCheckout(GuardEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        if ($order->getItems()->isEmpty()) {
            $event->addTransitionBlocker(new TransitionBlocker('La commande ne contient aucun article.', self::CODE_NO_ITEMS));
        }

        $address = $order->getShippingAddress();
        if (null === $address) {
            $event->addTransitionBlocker(new TransitionBlocker('L\'adresse de livraison est manquante.', self::CODE_NO_ADDRESS));
        } elseif (null === ShippingCountry::tryFrom($address->country)) {
            $event->addTransitionBlocker(new TransitionBlocker('Nous ne livrons pas dans ce pays.', self::CODE_COUNTRY_NOT_SERVED));
        }

        if ($order->getTotalInCents() <= 0) {
            $event->addTransitionBlocker(new TransitionBlocker('Le total de la commande doit être supérieur à zéro.', self::CODE_ZERO_TOTAL));
        }
    }
}
