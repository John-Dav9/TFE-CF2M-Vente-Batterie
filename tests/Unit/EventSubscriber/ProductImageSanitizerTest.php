<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\EventSubscriber\ProductImageSanitizer;
use PHPUnit\Framework\TestCase;
use Vich\UploaderBundle\Event\Events;

final class ProductImageSanitizerTest extends TestCase
{
    /** @var list<string> */
    private array $fichiers = [];

    protected function tearDown(): void
    {
        foreach ($this->fichiers as $fichier) {
            @unlink($fichier);
        }
    }

    private function chemin(string $extension): string
    {
        return $this->fichiers[] = sys_get_temp_dir().'/sanit-'.bin2hex(random_bytes(4)).'.'.$extension;
    }

    /**
     * JPEG valide contenant un segment APP1 « Exif » (avec un faux GPS) et un commentaire COM.
     */
    public static function jpegAvecExif(string $chemin): void
    {
        $image = imagecreatetruecolor(24, 16);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();

        $exif = "Exif\0\0".'MM'."\0*\0\0\0\x08".'GPS-48.8566N-2.3522E appareil-secret';
        $app1 = "\xFF\xE1".pack('n', \strlen($exif) + 2).$exif;
        $commentaire = 'commentaire-secret';
        $com = "\xFF\xFE".pack('n', \strlen($commentaire) + 2).$commentaire;
        file_put_contents($chemin, substr($jpeg, 0, 2).$app1.$com.substr($jpeg, 2));
    }

    public function testLeReencodageSupprimeExifEtCommentairesDUnJpeg(): void
    {
        $chemin = $this->chemin('jpg');
        self::jpegAvecExif($chemin);
        $avant = (string) file_get_contents($chemin);
        self::assertStringContainsString('Exif', $avant, 'Pré-condition : le fichier de départ contient bien de l\'EXIF.');
        self::assertStringContainsString('commentaire-secret', $avant);

        (new ProductImageSanitizer())->sanitize($chemin);

        $apres = (string) file_get_contents($chemin);
        self::assertStringNotContainsString('Exif', $apres, 'Plus aucun segment EXIF.');
        self::assertStringNotContainsString('GPS-48', $apres);
        self::assertStringNotContainsString('commentaire-secret', $apres, 'Le commentaire JPEG est supprimé.');
        $info = getimagesize($chemin);
        self::assertNotFalse($info, 'Le résultat reste une image lisible.');
        self::assertSame(\IMAGETYPE_JPEG, $info[2], 'Le format d\'origine est conservé.');
        self::assertSame([24, 16], [$info[0], $info[1]], 'Les dimensions sont conservées.');
    }

    public function testUnPngConserveSonFormatEtSaTransparence(): void
    {
        $chemin = $this->chemin('png');
        $image = imagecreatetruecolor(10, 10);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 255, 0, 0, 127));
        imagepng($image, $chemin);

        (new ProductImageSanitizer())->sanitize($chemin);

        $info = getimagesize($chemin);
        self::assertNotFalse($info);
        self::assertSame(\IMAGETYPE_PNG, $info[2]);
        $relue = imagecreatefrompng($chemin);
        self::assertNotFalse($relue);
        self::assertSame(127, (imagecolorat($relue, 0, 0) >> 24) & 0x7F, 'Le pixel reste entièrement transparent.');
    }

    public function testUnWebpResteUnWebp(): void
    {
        $chemin = $this->chemin('webp');
        imagewebp(imagecreatetruecolor(8, 8), $chemin);

        (new ProductImageSanitizer())->sanitize($chemin);

        $info = getimagesize($chemin);
        self::assertNotFalse($info);
        self::assertSame(\IMAGETYPE_WEBP, $info[2]);
    }

    public function testUnFichierQuiNEstPasUneImageEstRefuse(): void
    {
        $chemin = $this->chemin('jpg');
        file_put_contents($chemin, '<?php echo "polyglotte";');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Format d\'image non pris en charge');

        (new ProductImageSanitizer())->sanitize($chemin);
    }

    public function testUnGifEstRefuse(): void
    {
        $chemin = $this->chemin('gif');
        imagegif(imagecreatetruecolor(4, 4), $chemin);

        $this->expectException(\RuntimeException::class);

        (new ProductImageSanitizer())->sanitize($chemin);
    }

    public function testLAbonnementEcouteLePreUploadDeVich(): void
    {
        self::assertSame([Events::PRE_UPLOAD => 'onPreUpload'], ProductImageSanitizer::getSubscribedEvents());
    }
}
