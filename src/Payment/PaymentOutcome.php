<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Issue d'une tentative de paiement, indépendante du fournisseur.
 */
enum PaymentOutcome: string
{
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Abandoned = 'abandoned';
}
