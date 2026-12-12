<?php

declare(strict_types=1);

namespace App\Service;

use App\Cart\Cart;
use App\Entity\Order;
use App\Entity\User;
use App\Exception\CheckoutException;
use App\Payment\PaymentGatewayInterface;
use App\Repository\OrderRepository;
use App\ValueObject\ShippingAddress;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Transforme le panier en commande « en attente de paiement » (snapshot des prix et noms).
 */
final class CheckoutService
{
    /** Fenêtre pendant laquelle une commande est considérée comme « juste passée » (double soumission). */
    private const JUST_PLACED_WINDOW = 'PT5M';

    public function __construct(
        private readonly CartService $cartService,
        private readonly EntityManagerInterface $entityManager,
        private readonly OrderRepository $orders,
        private readonly ClockInterface $clock,
        private readonly PaymentGatewayInterface $paymentGateway,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
    }

    public function currentCart(): Cart
    {
        return $this->cartService->getCart();
    }

    /**
     * @throws CheckoutException paiement indisponible, email non vérifié, panier vide ou modifié, ou transition « checkout » bloquée
     */
    public function placeOrder(User $customer, ShippingAddress $address, string $cartFingerprint): Order
    {
        // Avant toute lecture ou écriture : sans paiement ouvert, aucune commande ne doit naître (ADR 0005, décision 4).
        if (!$this->paymentGateway->isAvailable()) {
            throw CheckoutException::paymentUnavailable();
        }

        // Défense en profondeur : #[RequireVerifiedEmail] redirige déjà en amont (ADR 0005, décision 5).
        if (!$customer->isVerified()) {
            throw CheckoutException::emailNotVerified();
        }

        $cart = $this->cartService->getCart();

        if ($cart->isEmpty()) {
            throw CheckoutException::emptyCart();
        }

        if ([] !== $cart->notices || !hash_equals($cart->fingerprint(), $cartFingerprint)) {
            throw CheckoutException::cartChanged();
        }

        foreach ($cart->lines as $line) {
            if ($line->quantity > $line->product->getStock()) {
                throw CheckoutException::cartChanged();
            }
        }

        $order = new Order($customer);
        foreach ($cart->lines as $line) {
            $order->addProduct($line->product, $line->quantity);
        }
        $order->setShippingAddress($address);

        // Vérification AVANT la transaction : une exception qui la traverse fermerait l'EntityManager.
        $blockers = $this->orderProcess->buildTransitionBlockerList($order, 'checkout');
        if (!$blockers->isEmpty()) {
            $messages = [];
            foreach ($blockers as $blocker) {
                $messages[] = $blocker->getMessage();
            }

            throw CheckoutException::blocked(implode(' ', $messages));
        }

        $this->entityManager->wrapInTransaction(function () use ($order): void {
            $this->entityManager->persist($order);
            $this->orderProcess->apply($order, 'checkout');
        });

        // Le panier n'est vidé qu'une fois la commande validée en base.
        $this->cartService->clear();

        return $order;
    }

    /**
     * Commande en attente de paiement passée il y a moins de 5 minutes (cas du double clic).
     */
    public function findJustPlacedOrder(User $customer): ?Order
    {
        $since = $this->clock->now()->sub(new \DateInterval(self::JUST_PLACED_WINDOW));

        return $this->orders->findLatestPendingSince($customer, \DateTimeImmutable::createFromInterface($since));
    }
}
