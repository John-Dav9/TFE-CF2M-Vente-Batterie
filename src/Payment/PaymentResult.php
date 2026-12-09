<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Résultat du traitement d'une issue de paiement : message français affichable et type de message Flash.
 */
final readonly class PaymentResult
{
    /**
     * @param 'success'|'error'|'info' $flashType
     */
    private function __construct(
        public PaymentOutcome $outcome,
        public bool $applied,
        public string $flashType,
        public string $message,
    ) {
    }

    public static function paid(string $reference): self
    {
        return new self(PaymentOutcome::Succeeded, true, 'success', \sprintf('Paiement accepté : la commande %s est payée. Un email de confirmation vous a été envoyé.', $reference));
    }

    public static function declined(): self
    {
        return new self(PaymentOutcome::Failed, false, 'error', 'Paiement refusé : fonds insuffisants. Vous pouvez réessayer.');
    }

    public static function abandoned(string $reference): self
    {
        return new self(PaymentOutcome::Abandoned, true, 'info', \sprintf('Paiement abandonné : la commande %s a été annulée.', $reference));
    }

    public static function notPayable(PaymentOutcome $outcome, string $reference): self
    {
        return new self($outcome, false, 'error', \sprintf('La commande %s n\'est plus en attente de paiement.', $reference));
    }

    public static function stockProblem(string $message): self
    {
        return new self(PaymentOutcome::Succeeded, false, 'error', $message.' La commande reste en attente de paiement : vous pouvez l\'annuler.');
    }
}
