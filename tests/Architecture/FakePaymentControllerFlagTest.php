<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use App\Controller\FakePaymentController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Garde-fou (ADR 0005, décision 4) : chaque action routée de FakePaymentController vérifie que la passerelle
 * est disponible (assertGatewayAvailable()) avant tout traitement, y compris une future action ajoutée.
 */
final class FakePaymentControllerFlagTest extends TestCase
{
    public function testChaqueActionRouteeVerifieLeFlag(): void
    {
        $classe = new \ReflectionClass(FakePaymentController::class);
        $lignes = file((string) $classe->getFileName(), \FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lignes);
        $actions = [];

        foreach ($classe->getMethods(\ReflectionMethod::IS_PUBLIC) as $methode) {
            if ([] === $methode->getAttributes(Route::class)) {
                continue;
            }
            $actions[] = $methode->getName();
            $corps = implode("\n", \array_slice($lignes, $methode->getStartLine() - 1, $methode->getEndLine() - $methode->getStartLine() + 1));

            self::assertStringContainsString('$this->assertGatewayAvailable();', $corps, \sprintf('%s() doit appeler assertGatewayAvailable().', $methode->getName()));
            // Le contrôle doit précéder toute autre instruction du corps.
            $apresAccolade = substr($corps, (int) strpos($corps, '{', (int) strpos($corps, ')')) + 1);
            self::assertStringStartsWith('$this->assertGatewayAvailable();', ltrim($apresAccolade), \sprintf('%s() doit vérifier le flag en premier.', $methode->getName()));
        }

        self::assertNotSame([], $actions, 'Aucune action routée trouvée : le test serait vide.');
    }

    public function testLeControleLeveUne404SiLaPasserelleEstIndisponible(): void
    {
        $methode = new \ReflectionMethod(FakePaymentController::class, 'assertGatewayAvailable');
        $lignes = file((string) $methode->getFileName(), \FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lignes);
        $source = implode("\n", \array_slice($lignes, $methode->getStartLine() - 1, $methode->getEndLine() - $methode->getStartLine() + 1));

        self::assertStringContainsString('isAvailable()', $source);
        self::assertStringContainsString('NotFoundHttpException', $source);
    }
}
