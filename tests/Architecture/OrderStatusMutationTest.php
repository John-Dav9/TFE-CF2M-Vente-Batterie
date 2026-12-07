<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Garde-fou : le statut d'une commande ne change que par le workflow « order_process ».
 */
final class OrderStatusMutationTest extends TestCase
{
    /**
     * @return list<string> chemins relatifs des fichiers fautifs
     */
    private function fichiersContenant(string $motif): array
    {
        $racine = \dirname(__DIR__, 2).'/src';
        $fautifs = [];
        foreach (Finder::create()->files()->name('*.php')->in($racine) as $fichier) {
            if (str_contains($fichier->getContents(), $motif)) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }

        return $fautifs;
    }

    public function testAucunAppelASetMarkingDansSrc(): void
    {
        // La déclaration « function setMarking( » dans Order.php ne correspond pas au motif « ->setMarking( ».
        self::assertSame([], $this->fichiersContenant('->setMarking('), 'setMarking() ne doit jamais être appelé depuis src/ (réservé au workflow).');
    }

    public function testAucunSetStatusDansSrc(): void
    {
        self::assertSame([], $this->fichiersContenant('setStatus('), 'setStatus() est interdit : utiliser le workflow.');
    }
}
