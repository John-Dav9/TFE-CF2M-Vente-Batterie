<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Demande d'expiration des commandes « en attente de paiement » abandonnées (émise par le Scheduler).
 */
final readonly class ExpirePendingOrders
{
}
