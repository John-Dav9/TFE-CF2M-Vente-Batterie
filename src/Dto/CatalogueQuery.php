<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Paramètres de requête du catalogue : page courante et filtre par marque.
 */
final readonly class CatalogueQuery
{
    public function __construct(
        #[Assert\Positive(message: 'La page doit être supérieure ou égale à 1.')]
        public int $page = 1,
        #[Assert\Length(max: 100)]
        public ?string $brand = null,
    ) {
    }

    public function brandOrNull(): ?string
    {
        return null === $this->brand || '' === trim($this->brand) ? null : trim($this->brand);
    }
}
