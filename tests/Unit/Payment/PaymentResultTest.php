<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Payment\PaymentOutcome;
use App\Payment\PaymentResult;
use PHPUnit\Framework\TestCase;

final class PaymentResultTest extends TestCase
{
    public function testPaiementAccepte(): void
    {
        $resultat = PaymentResult::paid('CMD-20261209-ABC123');

        self::assertSame(PaymentOutcome::Succeeded, $resultat->outcome);
        self::assertTrue($resultat->applied, 'Le paiement accepté est appliqué.');
        self::assertSame('success', $resultat->flashType);
        self::assertStringContainsString('CMD-20261209-ABC123', $resultat->message);
        self::assertStringContainsString('est payée', $resultat->message);
    }

    public function testPaiementRefuse(): void
    {
        $resultat = PaymentResult::declined();

        self::assertSame(PaymentOutcome::Failed, $resultat->outcome);
        self::assertFalse($resultat->applied, 'Un refus ne change aucun état.');
        self::assertSame('error', $resultat->flashType);
        self::assertStringContainsString('fonds insuffisants', $resultat->message);
        self::assertStringContainsString('réessayer', $resultat->message);
    }

    public function testPaiementAbandonne(): void
    {
        $resultat = PaymentResult::abandoned('CMD-1');

        self::assertSame(PaymentOutcome::Abandoned, $resultat->outcome);
        self::assertTrue($resultat->applied);
        self::assertSame('info', $resultat->flashType);
        self::assertStringContainsString('CMD-1', $resultat->message);
        self::assertStringContainsString('annulée', $resultat->message);
    }

    public function testCommandeNonPayableConserveLIssueDemandee(): void
    {
        $resultat = PaymentResult::notPayable(PaymentOutcome::Abandoned, 'CMD-2');

        self::assertSame(PaymentOutcome::Abandoned, $resultat->outcome);
        self::assertFalse($resultat->applied);
        self::assertSame('error', $resultat->flashType);
        self::assertSame('La commande CMD-2 n\'est plus en attente de paiement.', $resultat->message);
    }

    public function testProblemeDeStockAjouteLaConsigne(): void
    {
        $resultat = PaymentResult::stockProblem('Stock insuffisant pour « Ride ».');

        self::assertSame(PaymentOutcome::Succeeded, $resultat->outcome);
        self::assertFalse($resultat->applied);
        self::assertSame('error', $resultat->flashType);
        self::assertStringStartsWith('Stock insuffisant pour « Ride ».', $resultat->message);
        self::assertStringContainsString('reste en attente de paiement', $resultat->message);
    }
}
