<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Validation de commande impossible ; le message, en français, est affichable tel quel.
 */
final class CheckoutException extends \DomainException
{
    public const EMPTY_CART = 'empty_cart';
    public const CART_CHANGED = 'cart_changed';
    public const BLOCKED = 'blocked';
    public const EMAIL_NOT_VERIFIED = 'email_not_verified';
    public const PAYMENT_UNAVAILABLE = 'payment_unavailable';

    private function __construct(string $message, private readonly string $reason)
    {
        parent::__construct($message);
    }

    public static function emptyCart(): self
    {
        return new self('Votre panier est vide.', self::EMPTY_CART);
    }

    public static function cartChanged(): self
    {
        return new self('Votre panier a changé (prix, quantités ou disponibilité) : vérifiez le récapitulatif avant de valider.', self::CART_CHANGED);
    }

    public static function blocked(string $message): self
    {
        return new self($message, self::BLOCKED);
    }

    public static function emailNotVerified(): self
    {
        return new self('Vérifiez votre adresse email avant de passer commande.', self::EMAIL_NOT_VERIFIED);
    }

    public static function paymentUnavailable(): self
    {
        return new self('Les commandes sont fermées : le paiement n\'est pas disponible sur ce site.', self::PAYMENT_UNAVAILABLE);
    }

    public function getReason(): string
    {
        return $this->reason;
    }
}
