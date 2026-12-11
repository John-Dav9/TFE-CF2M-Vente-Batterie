<?php

declare(strict_types=1);

namespace App\Story;

use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\String\UnicodeString;

/**
 * Génère des images de substitution (JPEG 800 x 800) avec GD : fond coloré par catégorie,
 * marque et nom du produit en texte. Aucune image n'est téléchargée (licences) ni versionnée.
 */
final class DemoImageGenerator
{
    private const TAILLE = 800;
    private const ECHELLE = 4;
    /** Police GD intégrée n° 5 : 9 x 15 pixels par caractère, agrandie par ECHELLE. */
    private const POLICE = 5;

    public function __construct(private readonly string $directory)
    {
    }

    /**
     * Crée (ou remplace) le fichier et renvoie son nom.
     *
     * @param array{int<0, 255>, int<0, 255>, int<0, 255>} $couleur
     */
    public function generate(string $brand, string $name, array $couleur): string
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new \RuntimeException(\sprintf('Impossible de créer le dossier « %s ».', $this->directory));
        }

        $filename = (new AsciiSlugger())->slug($name)->lower()->toString().'.jpg';

        // Dessin à l'échelle 1/ECHELLE puis agrandissement : la police intégrée est trop petite à 800 px.
        $petite = self::TAILLE / self::ECHELLE;
        $canevas = imagecreatetruecolor($petite, $petite);
        $fond = imagecolorallocate($canevas, ...$couleur) ?: 0;
        $clair = imagecolorallocate($canevas, 255, 255, 255) ?: 0;
        $bandeau = imagecolorallocate($canevas, (int) ($couleur[0] * 0.65), (int) ($couleur[1] * 0.65), (int) ($couleur[2] * 0.65)) ?: 0;
        imagefilledrectangle($canevas, 0, 0, $petite - 1, $petite - 1, $fond);
        imagefilledrectangle($canevas, 0, 0, $petite - 1, 40, $bandeau);

        $caracteresParLigne = (int) floor(($petite - 20) / imagefontwidth(self::POLICE));
        $y = 12;
        imagestring($canevas, self::POLICE, 10, $y, $this->ascii(mb_strtoupper($brand)), $clair);

        $y = 70;
        foreach ($this->decouper($this->ascii($name), $caracteresParLigne) as $ligne) {
            imagestring($canevas, self::POLICE, 10, $y, $ligne, $clair);
            $y += imagefontheight(self::POLICE) + 6;
        }

        $image = imagecreatetruecolor(self::TAILLE, self::TAILLE);
        imagecopyresized($image, $canevas, 0, 0, 0, 0, self::TAILLE, self::TAILLE, $petite, $petite);

        $chemin = $this->directory.'/'.$filename;
        if (!imagejpeg($image, $chemin, 80)) {
            throw new \RuntimeException(\sprintf('Impossible d\'écrire l\'image « %s ».', $chemin));
        }
        chmod($chemin, 0644);

        return $filename;
    }

    private function ascii(string $texte): string
    {
        return (new UnicodeString($texte))->ascii()->toString();
    }

    /**
     * @return list<string>
     */
    private function decouper(string $texte, int $largeur): array
    {
        return array_values(array_filter(explode("\n", wordwrap($texte, $largeur, "\n", true))));
    }
}
