<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Category;
use App\Repository\CategoryRepository;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Menu de navigation : catégories racines et leurs sous-catégories.
 */
#[AsTwigComponent]
final class CategoryMenu
{
    public function __construct(private readonly CategoryRepository $categories)
    {
    }

    /**
     * @return list<Category>
     */
    public function getCategories(): array
    {
        return $this->categories->findRootsWithChildren();
    }
}
