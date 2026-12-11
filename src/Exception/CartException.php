<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Demande impossible sur le panier ; le message, en français, est affichable tel quel.
 */
final class CartException extends \DomainException
{
    public static function invalidProductId(): self
    {
        return new self('Produit invalide.');
    }

    public static function productNotFound(): self
    {
        return new self("Ce produit n'existe pas ou n'est plus proposé.");
    }

    public static function outOfStock(string $productName): self
    {
        return new self(\sprintf('« %s » est en rupture de stock.', $productName));
    }

    public static function invalidQuantity(): self
    {
        return new self('Quantité invalide.');
    }

    public static function cartFull(int $maxLines): self
    {
        return new self(\sprintf('Votre panier est plein (%d produits différents au maximum).', $maxLines));
    }
}
