<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Category;
use App\Entity\Product;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ProductCatalogueQueryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function repository(): ProductRepository
    {
        return self::getContainer()->get(ProductRepository::class);
    }

    private function sousCategorie(string $nom = 'Rides', ?Category $racine = null): Category
    {
        return CategoryFactory::createOne(['name' => $nom, 'parent' => $racine ?? CategoryFactory::createOne(['name' => 'Racine '.$nom])]);
    }

    /**
     * Fixe la date de création (déterminisme du tri) puis enregistre.
     */
    private function dater(Product $produit, string $date): Product
    {
        $propriete = new \ReflectionProperty($produit, 'createdAt');
        $propriete->setValue($produit, new \DateTimeImmutable($date));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        return $produit;
    }

    public function testPaginationDouzeProduitsParPage(): void
    {
        $sous = $this->sousCategorie();
        ProductFactory::createMany(25, ['category' => $sous]);

        $page1 = $this->repository()->findActivePage(null, null, 1);
        $page3 = $this->repository()->findActivePage(null, null, 3);

        self::assertCount(12, $page1->items);
        self::assertSame(25, $page1->total);
        self::assertSame(3, $page1->pagesCount());
        self::assertSame(12, $page1->perPage);
        self::assertCount(1, $page3->items, 'La dernière page contient le reste.');
    }

    public function testPageAuDelaDeLaDerniereEstVide(): void
    {
        ProductFactory::createMany(3, ['category' => $this->sousCategorie()]);

        $page = $this->repository()->findActivePage(null, null, 5);

        self::assertCount(0, $page->items);
        self::assertSame(3, $page->total);
        self::assertSame(5, $page->page);
    }

    public function testPageInferieureAUnEstRamenee(): void
    {
        ProductFactory::createMany(2, ['category' => $this->sousCategorie()]);

        $page = $this->repository()->findActivePage(null, null, -3);

        self::assertSame(1, $page->page);
        self::assertCount(2, $page->items);
    }

    public function testFiltreSurUneRacineInclutLesSousCategories(): void
    {
        $racine = CategoryFactory::createOne(['name' => 'Cymbales']);
        $rides = $this->sousCategorie('Rides', $racine);
        $crashs = $this->sousCategorie('Crashs', $racine);
        $autre = $this->sousCategorie('Peaux');
        ProductFactory::createOne(['category' => $rides]);
        ProductFactory::createOne(['category' => $crashs]);
        ProductFactory::createOne(['category' => $autre]);

        self::assertSame(2, $this->repository()->findActivePage($racine, null, 1)->total);
        self::assertSame(1, $this->repository()->findActivePage($rides, null, 1)->total);
        self::assertSame(3, $this->repository()->findActivePage(null, null, 1)->total);
    }

    public function testFiltreParMarqueExact(): void
    {
        $sous = $this->sousCategorie();
        ProductFactory::createOne(['category' => $sous, 'brand' => 'Zildjian']);
        ProductFactory::createOne(['category' => $sous, 'brand' => 'Zildjian']);
        ProductFactory::createOne(['category' => $sous, 'brand' => 'Sabian']);

        $page = $this->repository()->findActivePage(null, 'Zildjian', 1);

        self::assertSame(2, $page->total);
        foreach ($page->items as $produit) {
            self::assertSame('Zildjian', $produit->getBrand());
        }
        self::assertSame(0, $this->repository()->findActivePage(null, 'Inconnue', 1)->total);
    }

    public function testFiltreCategorieEtMarqueCombines(): void
    {
        $rides = $this->sousCategorie('Rides');
        $peaux = $this->sousCategorie('Peaux');
        ProductFactory::createOne(['category' => $rides, 'brand' => 'Zildjian']);
        ProductFactory::createOne(['category' => $rides, 'brand' => 'Sabian']);
        ProductFactory::createOne(['category' => $peaux, 'brand' => 'Zildjian']);

        self::assertSame(1, $this->repository()->findActivePage($rides, 'Zildjian', 1)->total);
    }

    public function testExclutLesProduitsInactifs(): void
    {
        $sous = $this->sousCategorie();
        ProductFactory::createOne(['category' => $sous, 'isActive' => true]);
        ProductFactory::createOne(['category' => $sous, 'isActive' => false]);

        $page = $this->repository()->findActivePage(null, null, 1);

        self::assertSame(1, $page->total);
        self::assertTrue($page->items[0]->isActive());
    }

    public function testTriParDateDeCreationDecroissanteEtNom(): void
    {
        $sous = $this->sousCategorie();
        $ancien = $this->dater(ProductFactory::createOne(['category' => $sous, 'name' => 'Ancien']), '2026-01-01 10:00:00');
        $recentB = $this->dater(ProductFactory::createOne(['category' => $sous, 'name' => 'B récent']), '2026-03-01 10:00:00');
        $recentA = $this->dater(ProductFactory::createOne(['category' => $sous, 'name' => 'A récent']), '2026-03-01 10:00:00');

        $noms = array_map(static fn (Product $p): string => $p->getName(), $this->repository()->findActivePage(null, null, 1)->items);

        self::assertSame(['A récent', 'B récent', 'Ancien'], $noms, 'Du plus récent au plus ancien, puis par nom croissant.');
    }

    public function testFindLatestActiveRespecteLaLimiteEtLOrdre(): void
    {
        $sous = $this->sousCategorie();
        foreach ([1, 2, 3, 4] as $i) {
            $this->dater(ProductFactory::createOne(['category' => $sous, 'name' => 'P'.$i]), \sprintf('2026-02-0%d 10:00:00', $i));
        }

        $noms = array_map(static fn (Product $p): string => $p->getName(), $this->repository()->findLatestActive(3));

        self::assertSame(['P4', 'P3', 'P2'], $noms);
    }

    public function testFindLatestActiveExclutLesInactifs(): void
    {
        $sous = $this->sousCategorie();
        $this->dater(ProductFactory::createOne(['category' => $sous, 'name' => 'Inactif récent', 'isActive' => false]), '2026-05-01 10:00:00');
        $this->dater(ProductFactory::createOne(['category' => $sous, 'name' => 'Actif']), '2026-01-01 10:00:00');

        $produits = $this->repository()->findLatestActive(8);

        self::assertCount(1, $produits);
        self::assertSame('Actif', $produits[0]->getName());
    }

    public function testFindLatestActiveSansProduit(): void
    {
        self::assertSame([], $this->repository()->findLatestActive());
    }
}
