<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use PHPUnit\Framework\TestCase;

final class CategoryTest extends TestCase
{
    public function testUneSousCategorieNePeutPasAvoirDEnfant(): void
    {
        $racine = new Category('Cymbales');
        $sousCategorie = (new Category('Rides'))->setParent($racine);

        $this->expectException(\InvalidArgumentException::class);
        (new Category('Rides fines'))->setParent($sousCategorie);
    }

    public function testUneCategorieNePeutPasEtreSonPropreParent(): void
    {
        $categorie = new Category('Peaux');

        $this->expectException(\InvalidArgumentException::class);
        $categorie->setParent($categorie);
    }

    public function testIsRootEtIsSubCategory(): void
    {
        $racine = new Category('Cymbales');
        $enfant = (new Category('Rides'))->setParent($racine);

        self::assertTrue($racine->isRoot(), 'Une catégorie sans parent est une racine.');
        self::assertFalse($racine->isSubCategory(), 'Une racine n\'est pas une sous-catégorie.');
        self::assertFalse($enfant->isRoot(), 'Une catégorie avec parent n\'est pas une racine.');
        self::assertTrue($enfant->isSubCategory(), 'Une catégorie avec parent est une sous-catégorie.');
    }

    public function testToStringAfficheParentPuisEnfant(): void
    {
        $racine = new Category('Cymbales');
        $enfant = (new Category('Rides'))->setParent($racine);

        self::assertSame('Cymbales', (string) $racine);
        self::assertSame('Cymbales > Rides', (string) $enfant);
    }
}
