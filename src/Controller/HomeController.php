<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Category;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    /**
     * Univers mis en avant sur l'accueil : slug de catégorie => photo statique (AssetMapper).
     * Une catégorie absente du catalogue est simplement ignorée.
     */
    private const UNIVERSES = [
        'batteries-acoustiques' => 'images/home/batteries-acoustiques.webp',
        'batteries-electroniques' => 'images/home/batteries-electroniques.webp',
        'percussions' => 'images/home/percussions.webp',
        'cymbales' => 'images/home/cymbales.webp',
    ];

    public function __construct(
        private readonly ProductRepository $products,
        private readonly CategoryRepository $categories,
    ) {
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(): Response
    {
        $roots = $this->categories->findRootsWithChildren();

        $bySlug = [];
        foreach ($roots as $root) {
            $bySlug[$root->getSlug()] = $root;
            foreach ($root->getChildren() as $child) {
                $bySlug[$child->getSlug()] = $child;
            }
        }

        $universes = [];
        foreach (self::UNIVERSES as $slug => $image) {
            $category = $bySlug[$slug] ?? null;
            if ($category instanceof Category) {
                $universes[] = ['category' => $category, 'image' => $image];
            }
        }

        return $this->render('home/index.html.twig', [
            'latestProducts' => $this->products->findLatestActive(4),
            'rootCategories' => $roots,
            'universes' => $universes,
        ]);
    }
}
