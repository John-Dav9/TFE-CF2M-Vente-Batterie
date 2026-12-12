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
     * Indique si le paiement est ouvert (passerelle factice désactivée hors démonstration, ADR 0005).
     * Quand elle renvoie false, aucune commande n'est créée et la page de paiement n'existe pas.
     */
    public function isAvailable(): bool;

    /**
     * Démarre le paiement d'une commande en attente.
     *
     * @return string URL vers laquelle rediriger le client
     */
    public function startPayment(Order $order): string;
}
