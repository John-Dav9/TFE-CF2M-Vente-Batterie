<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CatalogueQuery;
use App\Entity\Category;
use App\Entity\Product;
use App\Repository\ProductRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

final class CatalogueController extends AbstractController
{
    public function __construct(private readonly ProductRepository $products)
    {
    }

    #[Route('/catalogue', name: 'app_catalogue', methods: ['GET'])]
    public function index(#[MapQueryString(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)] CatalogueQuery $query = new CatalogueQuery()): Response
    {
        return $this->renderList(null, $query);
    }

    #[Route('/catalogue/{slug}', name: 'app_catalogue_category', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function category(
        #[MapEntity(mapping: ['slug' => 'slug'])] Category $category,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)] CatalogueQuery $query = new CatalogueQuery(),
    ): Response {
        return $this->renderList($category, $query);
    }

    #[Route('/produit/{id}', name: 'app_product_show', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['GET'])]
    public function show(#[MapEntity] Product $product): Response
    {
        if (!$product->isActive()) {
            throw new NotFoundHttpException('Produit introuvable.');
        }

        return $this->render('catalogue/show.html.twig', ['product' => $product]);
    }

    private function renderList(?Category $category, CatalogueQuery $query): Response
    {
        return $this->render('catalogue/index.html.twig', [
            'category' => $category,
            'page' => $this->products->findActivePage($category, $query->brandOrNull(), $query->page),
            'brands' => $this->products->findDistinctBrands(),
            'currentBrand' => $query->brandOrNull(),
        ]);
    }
}
