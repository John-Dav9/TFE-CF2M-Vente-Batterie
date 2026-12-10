<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Exception\OrderTransitionException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Transitions de commande déclenchées par le client (ou par la passerelle de paiement).
 */
final class OrderService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
    }

    /**
     * Annule une commande en attente de paiement (relecture verrouillée contre les transitions concurrentes).
     *
     * @throws OrderTransitionException si la commande n'est plus annulable
     */
    public function cancel(Order $order): void
    {
        if (!$this->applyLocked($order, 'cancel')) {
            throw OrderTransitionException::cannotCancel($order->getReference());
        }
    }

    /**
     * Expédie une commande payée (date et email portés par les subscribers de completed.ship).
     *
     * @throws OrderTransitionException si la commande n'est plus expédiable
     */
    public function ship(Order $order): void
    {
        if (!$this->applyLocked($order, 'ship')) {
            throw OrderTransitionException::cannotShip($order->getReference());
        }
    }

    /**
     * Rembourse une commande payée ou expédiée (le stock n'est pas remis, ADR 0004).
     *
     * @throws OrderTransitionException si la commande n'est plus remboursable
     */
    public function refund(Order $order): void
    {
        if (!$this->applyLocked($order, 'refund')) {
            throw OrderTransitionException::cannotRefund($order->getReference());
        }
    }

    /**
     * Applique une transition sous verrou pessimiste ; renvoie false si elle n'est (plus) pas possible.
     * Aucune exception métier ne traverse wrapInTransaction() (elle fermerait l'EntityManager).
     */
    private function applyLocked(Order $order, string $transition): bool
    {
        if (!$this->orderProcess->can($order, $transition)) {
            return false;
        }

        return $this->entityManager->wrapInTransaction(function () use ($order, $transition): bool {
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);

            if (!$this->orderProcess->can($order, $transition)) {
                return false;
            }

            $this->orderProcess->apply($order, $transition);

            return true;
        });
    }
}
