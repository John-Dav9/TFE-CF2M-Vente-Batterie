<?php

declare(strict_types=1);

namespace App\Tests\Integration\Workflow;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class WorkflowDumpTest extends KernelTestCase
{
    public function testLeGrapheDuWorkflowContientPlacesEtTransitions(): void
    {
        $application = new Application(self::bootKernel());
        $tester = new CommandTester($application->find('workflow:dump'));

        $statut = $tester->execute(['name' => 'order_process']);
        $dot = $tester->getDisplay();

        self::assertSame(0, $statut, 'La commande workflow:dump doit réussir.');
        self::assertStringContainsString('digraph workflow', $dot);
        foreach (['cart', 'pending_payment', 'paid', 'shipped', 'cancelled', 'refunded'] as $place) {
            self::assertStringContainsString(\sprintf('label="%s"', $place), $dot, "La place « $place » doit figurer dans le graphe.");
        }
        foreach (['checkout', 'pay', 'ship', 'cancel', 'refund'] as $transition) {
            self::assertStringContainsString(\sprintf('label="%s"', $transition), $dot, "La transition « $transition » doit figurer dans le graphe.");
        }
        self::assertSame(6, substr_count($dot, '->'), 'Six arcs : checkout, pay, ship, cancel, refund (x2 sources).');
    }
}
