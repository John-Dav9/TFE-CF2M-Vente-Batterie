<?php

declare(strict_types=1);

namespace App\Story;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Zenstruck\Foundry\Story;

/**
 * Catalogue de démonstration : catégories (2 niveaux), produits et images.
 * Image d'un produit : copie de la photo de sa sous-catégorie (`fixtures/photos/`, voir DemoPhotoImporter)
 * si elle existe, sinon image générée avec GD (DemoImageGenerator).
 * Les données viennent de DemoCatalog (listes en dur, déterministes).
 * Les images sont écrites dans le dossier `app.demo_images_dir` (public/uploads/products, créé au besoin).
 */
final class CatalogStory extends Story
{
    public function __construct(
        #[Autowire('%app.demo_images_dir%')]
        private readonly string $imagesDir,
        #[Autowire('%app.demo_photos_dir%')]
        private readonly string $photosDir,
    ) {
    }

    public function build(): void
    {
        $generateur = new DemoImageGenerator($this->imagesDir);
        $photos = new DemoPhotoImporter($this->photosDir, $this->imagesDir);

        foreach (DemoCatalog::categories() as $positionRacine => $donneesRacine) {
            $racine = CategoryFactory::createOne([
                'name' => $donneesRacine['name'],
                'description' => $donneesRacine['description'],
                'position' => $positionRacine + 1,
            ]);

            foreach ($donneesRacine['subs'] as $positionSous => $donneesSous) {
                $sous = CategoryFactory::createOne([
                    'name' => $donneesSous['name'],
                    'description' => $donneesSous['description'],
                    'parent' => $racine,
                    'position' => $positionSous + 1,
                ]);

                foreach ($donneesSous['products'] as $produit) {
                    [$nom, $marque, $prix, $stock, $description] = $produit;
                    ProductFactory::createOne([
                        'category' => $sous,
                        'name' => $nom,
                        'brand' => $marque,
                        'description' => $description,
                        'priceInCents' => $prix,
                        'stock' => $stock,
                        'isActive' => $produit[5] ?? true,
                        'imageFilename' => $photos->import($sous->getSlug(), $nom) ?? $generateur->generate($marque, $nom, $donneesRacine['color']),
                    ]);
                }
            }
        }
    }
}
