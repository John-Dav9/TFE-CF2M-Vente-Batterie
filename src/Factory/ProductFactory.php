<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Product;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Product>
 */
final class ProductFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Product::class;
    }

    /**
     * La catégorie par défaut est une sous-catégorie (parent racine créé à la volée).
     * Les prix sont en centimes (int).
     *
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'category' => CategoryFactory::new(['parent' => CategoryFactory::new()]),
            'name' => self::faker()->randomElement([
                'Caisse claire Ludwig Supraphonic 14"',
                'Cymbale ride Zildjian K Custom 20"',
                'Pédale de grosse caisse Pearl Eliminator',
                'Peau Remo Ambassador claire 14"',
                'Djembé artisanal 30 cm',
                'Baguettes Vic Firth 5A en hickory',
                'Charleston Sabian HHX 14"',
            ]),
            'brand' => self::faker()->randomElement(['Ludwig', 'Zildjian', 'Pearl', 'Remo', 'Vic Firth', 'Sabian']),
            'description' => 'Instrument de qualité pour batteurs et percussionnistes.',
            'priceInCents' => self::faker()->numberBetween(990, 250000),
            'stock' => self::faker()->numberBetween(0, 50),
            'imageFilename' => null,
            'isActive' => true,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Product {
            $product = new Product($attributes['name'], $attributes['category'], (int) $attributes['priceInCents']);
            $product
                ->setBrand($attributes['brand'])
                ->setDescription($attributes['description'])
                ->setImageFilename($attributes['imageFilename'])
                ->setIsActive((bool) $attributes['isActive'])
                ->initializeStock((int) $attributes['stock'])
            ;

            return $product;
        });
    }
}
