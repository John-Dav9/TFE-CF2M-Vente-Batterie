<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Category;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Category>
 */
final class CategoryFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Category::class;
    }

    /**
     * Catégorie racine par défaut ; passer « parent » pour obtenir une sous-catégorie.
     * Le slug est laissé vide : il est généré par CategorySlugListener à la persistance.
     *
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'name' => self::faker()->randomElement([
                'Batteries acoustiques', 'Batteries électroniques', 'Cymbales', 'Peaux',
                'Percussions à main', 'Baguettes', 'Pédales', 'Hardware',
                'Caisses claires', 'Accessoires',
            ]).' '.self::faker()->unique()->numberBetween(1, 100000),
            'parent' => null,
            'slug' => '',
            'description' => null,
            'position' => 0,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Category {
            $category = new Category($attributes['name']);
            $category
                ->setSlug((string) $attributes['slug'])
                ->setDescription($attributes['description'])
                ->setPosition((int) $attributes['position'])
            ;
            if (null !== $attributes['parent']) {
                $category->setParent($attributes['parent']);
            }

            return $category;
        });
    }
}
