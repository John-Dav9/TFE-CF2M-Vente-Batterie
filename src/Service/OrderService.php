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
        if (!$this->orderProcess->can($order, 'cancel')) {
            throw OrderTransitionException::cannotCancel($order->getReference());
        }

        // Aucune exception ne traverse wrapInTransaction() (elle fermerait l'EntityManager).
        $cancelled = $this->entityManager->wrapInTransaction(function () use ($order): bool {
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);

            if (!$this->orderProcess->can($order, 'cancel')) {
                return false;
            }

            $this->orderProcess->apply($order, 'cancel');

            return true;
        });

        if (!$cancelled) {
            throw OrderTransitionException::cannotCancel($order->getReference());
        }
    }
}
