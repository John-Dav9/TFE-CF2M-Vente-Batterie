<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Category;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use Symfony\Component\String\Slugger\SluggerInterface;

/**
 * Génère le slug d'une catégorie à partir de son nom lorsqu'il est laissé vide.
 */
#[AsEntityListener(event: Events::prePersist, entity: Category::class)]
#[AsEntityListener(event: Events::preUpdate, entity: Category::class)]
final class CategorySlugListener
{
    public function __construct(
        private readonly SluggerInterface $slugger,
    ) {
    }

    public function prePersist(Category $category): void
    {
        $this->ensureSlug($category);
    }

    public function preUpdate(Category $category): void
    {
        $this->ensureSlug($category);
    }

    private function ensureSlug(Category $category): void
    {
        if ('' === $category->getSlug()) {
            $category->setSlug(mb_strtolower($this->slugger->slug($category->getName())->toString()));
        }
    }
}
