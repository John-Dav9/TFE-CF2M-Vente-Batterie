<?php

declare(strict_types=1);

namespace App\Tests\Integration\Durcissement;

use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Payment\PaymentOutcome;
use App\Service\AuditAuthor;
use App\Service\OrderService;
use App\Service\PaymentService;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Journaux « audit » (hors requête : auteur « système ») et « payment » (sans donnée personnelle), ADR 0005.
 */
final class JournalAuditServiceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function brancher(string $canal): TestHandler
    {
        $logger = self::getContainer()->get('monolog.logger.'.$canal);
        \assert($logger instanceof Logger);
        $handler = new TestHandler();
        $logger->pushHandler($handler);

        return $handler;
    }

    public function testTransitionHorsRequeteAPourAuteurSysteme(): void
    {
        $audit = $this->brancher('audit');
        $commande = OrderFactory::createOne(['status' => OrderStatus::PendingPayment]);

        self::getContainer()->get(OrderService::class)->cancel($commande);

        $transitions = array_values(array_filter(
            $audit->getRecords(),
            static fn ($r): bool => 'Transition de commande.' === $r->message && 'cancel' === $r->context['transition'],
        ));
        self::assertCount(1, $transitions);
        self::assertSame('système', $transitions[0]->context['author']);
        self::assertSame(AuditAuthor::SYSTEM, $transitions[0]->context['author']);
        self::assertSame($commande->getReference(), $transitions[0]->context['order']);
        self::assertSame(['pending_payment'], $transitions[0]->context['from']);
        self::assertSame(['cancelled'], $transitions[0]->context['to']);
    }

    public function testLeServiceDAuteurNeConnaitPasLeCompteDeDemoHorsRequete(): void
    {
        self::assertFalse(self::getContainer()->get(AuditAuthor::class)->isDemoAccount());
    }

    public function testLePaiementJournaliseSansEmailNiAdresse(): void
    {
        $paiement = $this->brancher('payment');
        $client = UserFactory::createOne(['email' => 'secret.client@exemple.test', 'firstName' => 'Claire', 'lastName' => 'Martin']);
        $commande = OrderFactory::createOne([
            'customer' => $client,
            'lines' => [[ProductFactory::createOne(['priceInCents' => 2000, 'stock' => 10]), 2]],
        ]);

        self::getContainer()->get(PaymentService::class)->handleOutcome($commande, PaymentOutcome::Succeeded);

        $enregistrements = $paiement->getRecords();
        self::assertCount(1, $enregistrements);
        $contexte = $enregistrements[0]->context;
        self::assertSame(['order' => $commande->getReference(), 'outcome' => 'Succeeded', 'applied' => true, 'amount_in_cents' => 4000], $contexte);
        $brut = json_encode([$enregistrements[0]->message, $contexte], \JSON_THROW_ON_ERROR);
        foreach (['secret.client@exemple.test', 'Claire', 'Martin', '12 rue de la Paix', 'Bruxelles'] as $donnee) {
            self::assertStringNotContainsString($donnee, $brut, \sprintf('Le journal de paiement ne doit pas contenir « %s ».', $donnee));
        }
    }

    public function testUnEchecDePaiementEstJournaliseCommeNonApplique(): void
    {
        $paiement = $this->brancher('payment');
        $commande = OrderFactory::createOne();

        self::getContainer()->get(PaymentService::class)->handleOutcome($commande, PaymentOutcome::Failed);

        $enregistrements = $paiement->getRecords();
        self::assertCount(1, $enregistrements);
        self::assertFalse($enregistrements[0]->context['applied']);
        self::assertSame('Failed', $enregistrements[0]->context['outcome']);
    }
}
