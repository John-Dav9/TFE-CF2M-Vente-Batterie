<?php

declare(strict_types=1);

namespace App\Story;

use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Importe, pour un produit de démo, une copie réencodée de la photo de sa sous-catégorie.
 *
 * Les photos sont versionnées dans `fixtures/photos/` : une par produit (`produits/<slug-du-produit>.*`,
 * prioritaire) ou une par sous-catégorie (`<slug-de-la-sous-categorie>.*`), extensions jpg|jpeg|png|webp.
 * Chaque produit reçoit sa propre copie (nom propre au produit) : les snapshots des commandes et
 * la suppression Vich restent indépendants. Le réencodage GD supprime les métadonnées (EXIF).
 * Le nom de fichier est `<slug-du-produit>-<8 premiers caractères hex du sha1 de la source>.jpg`.
 * Si aucune photo n'existe pour la sous-catégorie, `import()` renvoie `null` (repli sur DemoImageGenerator).
 */
final class DemoPhotoImporter
{
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];
    public const DOSSIER_PRODUITS = 'produits';
    public const LARGEUR_MAX = 1600;
    /** Dimension maximale acceptée en entrée (cohérente avec `Assert\Image` du produit). */
    public const DIMENSION_MAX_SOURCE = 4000;
    private const QUALITE_JPEG = 85;

    public function __construct(
        private readonly string $photosDirectory,
        private readonly string $imagesDirectory,
    ) {
    }

    /**
     * Cherche la photo à utiliser : celle du produit (`produits/<slug-du-produit>.*`), sinon celle
     * de la sous-catégorie (`<slug-de-la-sous-categorie>.*`), sinon `null`.
     */
    public function find(string $categorySlug, string $productSlug = ''): ?string
    {
        if ('' !== $productSlug) {
            $photo = $this->chercher($this->photosDirectory.'/'.self::DOSSIER_PRODUITS.'/'.$productSlug);
            if (null !== $photo) {
                return $photo;
            }
        }

        return $this->chercher($this->photosDirectory.'/'.$categorySlug);
    }

    /**
     * Écrit la copie réencodée (JPEG) du produit et renvoie son nom de fichier, ou `null` sans photo.
     */
    public function import(string $categorySlug, string $productName): ?string
    {
        $slugProduit = $this->slugDuProduit($productName);
        $source = $this->find($categorySlug, $slugProduit);
        if (null === $source) {
            return null;
        }

        $taille = @getimagesize($source);
        if (false === $taille || $taille[0] < 1 || $taille[1] < 1) {
            throw new \RuntimeException(\sprintf('La photo « %s » n\'est pas une image valide.', $source));
        }
        if ($taille[0] > self::DIMENSION_MAX_SOURCE || $taille[1] > self::DIMENSION_MAX_SOURCE) {
            throw new \RuntimeException(\sprintf('La photo « %s » dépasse %d px.', $source, self::DIMENSION_MAX_SOURCE));
        }

        $contenu = file_get_contents($source);
        $image = false === $contenu ? false : @imagecreatefromstring($contenu);
        if (false === $image) {
            throw new \RuntimeException(\sprintf('Impossible de décoder la photo « %s ».', $source));
        }

        $image = $this->orienter($image, $source);
        $image = $this->reduire($image);
        $image = $this->aplatir($image);

        if (!is_dir($this->imagesDirectory) && !mkdir($this->imagesDirectory, 0775, true) && !is_dir($this->imagesDirectory)) {
            throw new \RuntimeException(\sprintf('Impossible de créer le dossier « %s ».', $this->imagesDirectory));
        }

        // Empreinte de la photo source dans le nom : l'URL des miniatures change avec la photo
        // (invalide les caches navigateur) et reste déterministe.
        $filename = $slugProduit.'-'.substr(sha1($contenu), 0, 8).'.jpg';
        $chemin = $this->imagesDirectory.'/'.$filename;
        if (!imagejpeg($image, $chemin, self::QUALITE_JPEG)) {
            throw new \RuntimeException(\sprintf('Impossible d\'écrire l\'image « %s ».', $chemin));
        }
        chmod($chemin, 0644);

        return $filename;
    }

    private function chercher(string $base): ?string
    {
        foreach (self::EXTENSIONS as $extension) {
            if (is_file($base.'.'.$extension)) {
                return $base.'.'.$extension;
            }
        }

        return null;
    }

    /**
     * Même slug que le nom de fichier des images GD (voir DemoImageGenerator).
     */
    public function slugDuProduit(string $productName): string
    {
        return (new AsciiSlugger())->slug($productName)->lower()->toString();
    }

    /**
     * Applique l'orientation EXIF (JPEG) avant que les métadonnées soient supprimées.
     */
    private function orienter(\GdImage $image, string $source): \GdImage
    {
        if (!\function_exists('exif_read_data') || !\in_array(strtolower(pathinfo($source, \PATHINFO_EXTENSION)), ['jpg', 'jpeg'], true)) {
            return $image;
        }

        $exif = @exif_read_data($source);
        $orientation = \is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;
        $angle = match ($orientation) {
            3 => 180.0,
            6 => -90.0,
            8 => 90.0,
            default => 0.0,
        };
        if (0.0 === $angle) {
            return $image;
        }

        return imagerotate($image, $angle, 0) ?: $image;
    }

    private function reduire(\GdImage $image): \GdImage
    {
        if (imagesx($image) <= self::LARGEUR_MAX) {
            return $image;
        }

        return imagescale($image, self::LARGEUR_MAX, -1, \IMG_BICUBIC) ?: $image;
    }

    /**
     * Pose l'image sur fond blanc (transparence PNG / WebP → JPEG).
     */
    private function aplatir(\GdImage $image): \GdImage
    {
        $largeur = imagesx($image);
        $hauteur = imagesy($image);
        $fond = imagecreatetruecolor($largeur, $hauteur);
        imagefill($fond, 0, 0, imagecolorallocate($fond, 255, 255, 255) ?: 0);
        imagecopy($fond, $image, 0, 0, 0, 0, $largeur, $hauteur);

        return $fond;
    }
}
