<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Garde-fou (ADR 0004) : chaque classe de src/Controller/Admin/ porte #[IsGranted('ROLE_ADMIN')].
 */
final class AdminControllersAccessTest extends TestCase
{
    public function testToutesLesClassesAdminPortentIsGrantedRoleAdmin(): void
    {
        $fichiers = Finder::create()->files()->name('*.php')->in(\dirname(__DIR__, 2).'/src/Controller/Admin');
        $classes = [];
        foreach ($fichiers as $fichier) {
            $classes[] = 'App\\Controller\\Admin\\'.$fichier->getBasename('.php');
        }

        self::assertNotSame([], $classes, 'Aucun contrôleur d\'administration trouvé : le test serait vide.');

        foreach ($classes as $classe) {
            /** @var class-string $classe */
            $attributs = (new \ReflectionClass($classe))->getAttributes(IsGranted::class);
            $roles = array_map(static fn (\ReflectionAttribute $a): mixed => $a->getArguments()[0] ?? null, $attributs);

            self::assertContains('ROLE_ADMIN', $roles, \sprintf('%s doit porter #[IsGranted(\'ROLE_ADMIN\')].', $classe));
        }
    }
}
