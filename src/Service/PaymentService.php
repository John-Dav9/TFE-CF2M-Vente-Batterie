<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Exception\OrderTransitionException;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentResult;
use App\Repository\ProductRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Point d'entrée unique du résultat d'un paiement (simulation interne, futur webhook Stripe) :
 * seul lieu qui touche au workflow pour payer ou abandonner une commande.
 */
final class PaymentService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductRepository $products,
        private readonly OrderService $orderService,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
        private readonly LoggerInterface $paymentLogger,
    ) {
    }

    public function handleOutcome(Order $order, PaymentOutcome $outcome): PaymentResult
    {
        $result = $this->process($order, $outcome);

        // Canal « payment » : référence, issue, application effective, montant en centimes ; jamais d'email ni d'adresse.
        $this->paymentLogger->info('Issue de paiement.', [
            'order' => $order->getReference(),
            'outcome' => $outcome->name,
            'applied' => $result->applied,
            'amount_in_cents' => $order->getTotalInCents(),
        ]);

        return $result;
    }

    private function process(Order $order, PaymentOutcome $outcome): PaymentResult
    {
        return match ($outcome) {
            PaymentOutcome::Succeeded => $this->pay($order),
            // Un échec ne change pas l'état : la commande reste payable ou annulable.
            PaymentOutcome::Failed => $this->orderProcess->can($order, 'pay')
                ? PaymentResult::declined()
                : PaymentResult::notPayable($outcome, $order->getReference()),
            PaymentOutcome::Abandoned => $this->abandon($order),
        };
    }

    private function abandon(Order $order): PaymentResult
    {
        try {
            $this->orderService->cancel($order);
        } catch (OrderTransitionException) {
            return PaymentResult::notPayable(PaymentOutcome::Abandoned, $order->getReference());
        }

        return PaymentResult::abandoned($order->getReference());
    }

    /**
     * Paiement atomique : verrou de la commande puis des produits, contrôle du stock, transition « pay ».
     * La décrémentation, « paidAt » et l'email sont portés par les subscribers de completed.pay,
     * dans la même transaction. Aucune exception métier ne traverse wrapInTransaction().
     */
    private function pay(Order $order): PaymentResult
    {
        if (!$this->orderProcess->can($order, 'pay')) {
            return PaymentResult::notPayable(PaymentOutcome::Succeeded, $order->getReference());
        }

        return $this->entityManager->wrapInTransaction(function () use ($order): PaymentResult {
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);

            if (!$this->orderProcess->can($order, 'pay')) {
                return PaymentResult::notPayable(PaymentOutcome::Succeeded, $order->getReference());
            }

            $productIds = [];
            foreach ($order->getItems() as $item) {
                $product = $item->getProduct();
                if (null === $product) {
                    return PaymentResult::stockProblem(\sprintf('« %s » n\'est plus disponible.', $item->getProductName()));
                }
                $productIds[] = $product->getId();
            }

            // Une seule requête SELECT ... FOR UPDATE : stock relu sous verrou.
            $locked = [];
            foreach ($this->products->findLockedByIds($productIds) as $product) {
                $locked[$product->getId()->toRfc4122()] = $product;
            }

            foreach ($order->getItems() as $item) {
                $key = $item->getProduct()?->getId()->toRfc4122() ?? '';
                if (isset($locked[$key]) && !$locked[$key]->isActive()) {
                    return PaymentResult::stockProblem(\sprintf('« %s » n\'est plus disponible à la vente.', $item->getProductName()));
                }
            }

            $requested = [];
            foreach ($order->getItems() as $item) {
                $key = $item->getProduct()?->getId()->toRfc4122() ?? '';
                $requested[$key] = ($requested[$key] ?? 0) + $item->getQuantity();
            }
            foreach ($order->getItems() as $item) {
                $key = $item->getProduct()?->getId()->toRfc4122() ?? '';
                if (!isset($locked[$key]) || $requested[$key] > $locked[$key]->getStock()) {
                    return PaymentResult::stockProblem(\sprintf('Stock insuffisant pour « %s ».', $item->getProductName()));
                }
            }

            $this->orderProcess->apply($order, 'pay');

            return PaymentResult::paid($order->getReference());
        });
    }
}
