<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalogue;

use App\Catalogue\ProductPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProductPageTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function nombresDePages(): iterable
    {
        yield 'aucun produit' => [0, 12, 1];
        yield 'un produit' => [1, 12, 1];
        yield 'exactement une page' => [12, 12, 1];
        yield 'un produit de plus' => [13, 12, 2];
        yield 'deux pages pleines' => [24, 12, 2];
        yield 'trois pages' => [25, 12, 3];
    }

    #[DataProvider('nombresDePages')]
    public function testPagesCount(int $total, int $parPage, int $attendu): void
    {
        $page = new ProductPage([], $total, 1, $parPage);

        self::assertSame($attendu, $page->pagesCount(), 'Le nombre de pages est arrondi au supérieur, minimum 1.');
    }

    public function testPremierePageSansPrecedentAvecSuivant(): void
    {
        $page = new ProductPage([], 30, 1, 12);

        self::assertFalse($page->hasPrevious());
        self::assertTrue($page->hasNext());
    }

    public function testPageIntermediaireAPrecedentEtSuivant(): void
    {
        $page = new ProductPage([], 30, 2, 12);

        self::assertTrue($page->hasPrevious());
        self::assertTrue($page->hasNext());
    }

    public function testDernierePageSansSuivant(): void
    {
        $page = new ProductPage([], 30, 3, 12);

        self::assertTrue($page->hasPrevious());
        self::assertFalse($page->hasNext());
    }

    public function testPageUniqueSansNavigation(): void
    {
        $page = new ProductPage([], 5, 1, 12);

        self::assertFalse($page->hasPrevious());
        self::assertFalse($page->hasNext());
    }

    public function testPageAuDelaDeLaDerniereSansSuivant(): void
    {
        $page = new ProductPage([], 5, 9, 12);

        self::assertTrue($page->hasPrevious());
        self::assertFalse($page->hasNext());
    }
}
