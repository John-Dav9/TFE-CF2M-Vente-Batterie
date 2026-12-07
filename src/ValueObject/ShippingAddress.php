<?php

declare(strict_types=1);

namespace App\ValueObject;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Adresse de livraison (objet valeur non mappé), copiée sur la commande au checkout.
 * Réutilisable comme DTO du formulaire de checkout.
 */
final readonly class ShippingAddress
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    public string $recipient;

    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public string $line1;

    #[Assert\Length(max: 255)]
    public ?string $line2;

    #[Assert\NotBlank]
    #[Assert\Length(max: 20)]
    #[Assert\Regex(pattern: '/^[A-Za-z0-9][A-Za-z0-9 -]{1,18}[A-Za-z0-9]$/', message: 'Code postal invalide.')]
    public string $postalCode;

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public string $city;

    #[Assert\NotBlank]
    #[Assert\Country]
    public string $country;

    #[Assert\Length(max: 30)]
    #[Assert\Regex(pattern: '/^\+?[0-9 ().-]{6,30}$/', message: 'Numéro de téléphone invalide.')]
    public ?string $phone;

    public function __construct(
        string $recipient,
        string $line1,
        ?string $line2,
        string $postalCode,
        string $city,
        string $country,
        ?string $phone = null,
    ) {
        $this->recipient = trim($recipient);
        $this->line1 = trim($line1);
        $this->line2 = self::emptyToNull($line2);
        $this->postalCode = trim($postalCode);
        $this->city = trim($city);
        $this->country = mb_strtoupper(trim($country));
        $this->phone = self::emptyToNull($phone);
    }

    private static function emptyToNull(?string $value): ?string
    {
        $value = null === $value ? null : trim($value);

        return '' === $value ? null : $value;
    }
}
