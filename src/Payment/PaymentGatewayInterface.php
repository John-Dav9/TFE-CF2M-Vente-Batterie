<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;

/**
 * Passerelle de paiement : isole le fournisseur (simulation interne, puis Stripe Test Mode)
 * des contrôleurs. Le résultat du paiement revient toujours par PaymentService::handleOutcome().
 */
interface PaymentGatewayInterface
{
    /**
     * Démarre le paiement d'une commande en attente.
     *
     * @return string URL vers laquelle rediriger le client
     */
    public function startPayment(Order $order): string;
}
