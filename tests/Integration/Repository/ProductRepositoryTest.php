<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Product;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ProductRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function repository(): ProductRepository
    {
        return self::getContainer()->get(ProductRepository::class);
    }

    public function testProduitPersisteRelitParSonUuid(): void
    {
        $sous = CategoryFactory::createOne(['name' => 'Rides', 'parent' => CategoryFactory::createOne(['name' => 'Cymbales'])]);
        $produit = ProductFactory::createOne(['category' => $sous, 'priceInCents' => 45099]);
        $uuid = $produit->getId();

        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $relu = $this->repository()->find($uuid);

        self::assertInstanceOf(Product::class, $relu);
        self::assertTrue($uuid->equals($relu->getId()));
        self::assertSame(45099, $relu->getPriceInCents());
        self::assertSame('Rides', $relu->getCategory()->getName());
    }

    public function testFindActiveByCategorySurUneRacineInclutLesSousCategories(): void
    {
        $racine = CategoryFactory::createOne(['name' => 'Cymbales']);
        $rides = CategoryFactory::createOne(['name' => 'Rides', 'parent' => $racine]);
        $crashs = CategoryFactory::createOne(['name' => 'Crashs', 'parent' => $racine]);
        $autre = CategoryFactory::createOne(['name' => 'Peaux', 'parent' => CategoryFactory::createOne(['name' => 'Accessoires'])]);

        ProductFactory::createOne(['category' => $rides]);
        ProductFactory::createOne(['category' => $crashs]);
        ProductFactory::createOne(['category' => $autre]);

        self::assertCount(2, $this->repository()->findActiveByCategory($racine), 'Les produits des sous-catégories de la racine sont renvoyés.');
        self::assertCount(1, $this->repository()->findActiveByCategory($rides));
    }

    public function testFiltreParMarque(): void
    {
        $sous = CategoryFactory::createOne(['parent' => CategoryFactory::createOne()]);
        ProductFactory::createOne(['category' => $sous, 'brand' => 'Zildjian']);
        ProductFactory::createOne(['category' => $sous, 'brand' => 'Sabian']);

        $resultat = $this->repository()->findActiveByCategory($sous, 'Zildjian');

        self::assertCount(1, $resultat);
        self::assertSame('Zildjian', $resultat[0]->getBrand());
    }

    public function testFindActiveByIdsAvecPlusieursUuid(): void
    {
        $sous = CategoryFactory::createOne(['parent' => CategoryFactory::createOne()]);
        $a = ProductFactory::createOne(['category' => $sous]);
        $b = ProductFactory::createOne(['category' => $sous]);
        ProductFactory::createOne(['category' => $sous]);

        $resultat = $this->repository()->findActiveByIds([$a->getId(), $b->getId()->toRfc4122()]);

        self::assertCount(2, $resultat, 'Les UUID (objet ou chaîne) doivent être résolus via leur forme binaire.');
        self::assertSame([], $this->repository()->findActiveByIds([]));
    }

    public function testProduitInactifExclu(): void
    {
        $sous = CategoryFactory::createOne(['parent' => CategoryFactory::createOne()]);
        $inactif = ProductFactory::createOne(['category' => $sous, 'isActive' => false]);

        self::assertSame([], $this->repository()->findActiveByCategory($sous));
        self::assertSame([], $this->repository()->findActiveByIds([$inactif->getId()]));
    }

    public function testFindDistinctBrands(): void
    {
        $sous = CategoryFactory::createOne(['parent' => CategoryFactory::createOne()]);
        ProductFactory::createOne(['category' => $sous, 'brand' => 'Sabian']);
        ProductFactory::createOne(['category' => $sous, 'brand' => 'Sabian']);
        ProductFactory::createOne(['category' => $sous, 'brand' => 'Zildjian']);
        ProductFactory::createOne(['category' => $sous, 'brand' => null]);
        ProductFactory::createOne(['category' => $sous, 'brand' => 'Pearl', 'isActive' => false]);

        self::assertSame(['Sabian', 'Zildjian'], $this->repository()->findDistinctBrands());
    }
}
