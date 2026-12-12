<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Vich\UploaderBundle\Event\Event;
use Vich\UploaderBundle\Event\Events;

/**
 * Réencode avec GD, dans le même format, toute image téléversée avant son enregistrement par Vich :
 * supprime les métadonnées (EXIF, GPS), les commentaires et les charges polyglottes (ADR 0005, décision 4).
 * Limite connue : l'orientation EXIF est perdue (extension exif absente), acceptable pour des photos préparées.
 *
 * Ne concerne que les téléversements Vich ; les fixtures (DemoPhotoImporter) réencodent déjà leurs images.
 */
final class ProductImageSanitizer implements EventSubscriberInterface
{
    private const QUALITE_JPEG = 90;
    private const QUALITE_WEBP = 90;

    public static function getSubscribedEvents(): array
    {
        return [Events::PRE_UPLOAD => 'onPreUpload'];
    }

    public function onPreUpload(Event $event): void
    {
        $file = $event->getMapping()->getFile($event->getObject());
        if (null === $file) {
            return;
        }

        $this->sanitize($file->getPathname());
    }

    /**
     * Réécrit le fichier sur place, dans son format d'origine.
     *
     * @throws \RuntimeException si le fichier n'est pas une image décodable de type JPEG, PNG ou WebP
     */
    public function sanitize(string $path): void
    {
        $info = @getimagesize($path);
        $type = false === $info ? null : $info[2];
        if (!\in_array($type, [\IMAGETYPE_JPEG, \IMAGETYPE_PNG, \IMAGETYPE_WEBP], true)) {
            throw new \RuntimeException('Format d\'image non pris en charge.');
        }

        $content = file_get_contents($path);
        $image = false === $content ? false : @imagecreatefromstring($content);
        if (false === $image) {
            throw new \RuntimeException('Image illisible.');
        }

        if (\IMAGETYPE_PNG === $type) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        $written = match ($type) {
            \IMAGETYPE_JPEG => imagejpeg($image, $path, self::QUALITE_JPEG),
            \IMAGETYPE_PNG => imagepng($image, $path),
            default => imagewebp($image, $path, self::QUALITE_WEBP),
        };

        if (!$written) {
            throw new \RuntimeException('Impossible de réécrire l\'image.');
        }
    }
}
