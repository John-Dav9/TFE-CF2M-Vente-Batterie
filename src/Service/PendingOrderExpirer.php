<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\OrderTransitionException;
use App\Repository\OrderRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Annule les commandes « en attente de paiement » abandonnées depuis plus de la durée configurée
 * (paramètre app.pending_order_ttl, 24 h). Aucune remise en stock (le stock n'est pas réservé, ADR 0003)
 * et aucun email d'annulation.
 */
final class PendingOrderExpirer
{
    /** Commandes traitées par exécution (le reste est repris à l'exécution suivante). */
    public const BATCH_SIZE = 100;

    private readonly \DateInterval $ttl;

    public function __construct(
        private readonly OrderRepository $orders,
        private readonly OrderService $orderService,
        #[Autowire('%app.pending_order_ttl%')]
        string $ttl,
    ) {
        $this->ttl = new \DateInterval($ttl);
    }

    /**
     * @return int nombre de commandes annulées
     */
    public function expire(\DateTimeImmutable $now): int
    {
        $expired = 0;

        foreach ($this->orders->findPendingPaymentCreatedBefore($now->sub($this->ttl), self::BATCH_SIZE) as $order) {
            try {
                $this->orderService->cancel($order);
                ++$expired;
            } catch (OrderTransitionException) {
                // Payée ou annulée entre la lecture et le verrou : rien à faire.
            }
        }

        return $expired;
    }
}
