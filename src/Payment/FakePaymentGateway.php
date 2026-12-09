<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Passerelle factice par défaut : renvoie la page de simulation interne.
 */
final class FakePaymentGateway implements PaymentGatewayInterface
{
    public function __construct(private readonly UrlGeneratorInterface $urlGenerator)
    {
    }

    public function startPayment(Order $order): string
    {
        return $this->urlGenerator->generate('app_fake_payment', ['id' => $order->getId()]);
    }
}
