<?php

declare(strict_types=1);

namespace App\Tests\Integration\Twig\Components;

use App\Factory\CategoryFactory;
use App\Twig\Components\CategoryMenu;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CategoryMenuTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLeMenuNeContientQueLesRacinesAvecLeursSousCategories(): void
    {
        $racine = CategoryFactory::createOne(['name' => 'Cymbales', 'position' => 1]);
        CategoryFactory::createOne(['name' => 'Rides', 'parent' => $racine]);

        $menu = self::getContainer()->get(CategoryMenu::class);
        $categories = $menu->getCategories();

        self::assertCount(1, $categories, 'Seules les catégories racines sont listées.');
        self::assertSame('Cymbales', $categories[0]->getName());
        self::assertCount(1, $categories[0]->getChildren(), 'La sous-catégorie est rattachée à sa racine.');
    }

    public function testMenuVideSansCategorie(): void
    {
        self::assertSame([], self::getContainer()->get(CategoryMenu::class)->getCategories());
    }
}
