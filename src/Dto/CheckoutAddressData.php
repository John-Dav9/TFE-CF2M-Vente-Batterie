<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use App\Enum\ShippingCountry;
use App\ValueObject\ShippingAddress;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Adresse saisie au checkout (modifiable : le formulaire l'hydrate), convertie en ShippingAddress.
 */
final class CheckoutAddressData
{
    #[Assert\NotBlank(message: 'Veuillez saisir le nom du destinataire.')]
    #[Assert\Length(max: 150, maxMessage: 'Le nom du destinataire ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $recipient = null;

    #[Assert\NotBlank(message: 'Veuillez saisir l\'adresse.')]
    #[Assert\Length(max: 255, maxMessage: 'L\'adresse ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $line1 = null;

    #[Assert\Length(max: 255, maxMessage: 'Le complément d\'adresse ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $line2 = null;

    #[Assert\NotBlank(message: 'Veuillez saisir le code postal.')]
    #[Assert\Length(max: 20, maxMessage: 'Le code postal ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $postalCode = null;

    #[Assert\NotBlank(message: 'Veuillez saisir la ville.')]
    #[Assert\Length(max: 100, maxMessage: 'La ville ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $city = null;

    #[Assert\NotNull(message: 'Veuillez choisir un pays de livraison.')]
    public ?ShippingCountry $country = null;

    #[Assert\Length(max: 30, maxMessage: 'Le téléphone ne peut pas dépasser {{ limit }} caractères.')]
    #[Assert\Regex(pattern: '/^\+?[0-9 ().-]{6,30}$/', message: 'Numéro de téléphone invalide.')]
    public ?string $phone = null;

    /** Empreinte du panier affiché (champ caché). */
    #[Assert\NotBlank(message: 'Le récapitulatif de commande a expiré : rechargez la page.')]
    public ?string $cartFingerprint = null;

    public static function forCustomer(User $customer, string $cartFingerprint): self
    {
        $data = new self();
        $data->recipient = trim($customer->getFirstName().' '.$customer->getLastName());
        $data->cartFingerprint = $cartFingerprint;

        return $data;
    }

    #[Assert\Callback]
    public function validatePostalCode(ExecutionContextInterface $context): void
    {
        if (null === $this->country || null === $this->postalCode || '' === trim($this->postalCode)) {
            return;
        }

        if (1 !== preg_match($this->country->postalCodePattern(), trim($this->postalCode))) {
            $context->buildViolation('Code postal invalide pour ce pays ({{ country }}).')
                ->setParameter('{{ country }}', $this->country->label())
                ->atPath('postalCode')
                ->addViolation();
        }
    }

    public function toShippingAddress(): ShippingAddress
    {
        return new ShippingAddress(
            (string) $this->recipient,
            (string) $this->line1,
            $this->line2,
            mb_strtoupper((string) $this->postalCode),
            (string) $this->city,
            $this->country?->value ?? '',
            $this->phone,
        );
    }
}
